<?php

namespace Vereinshafen\Core\Install;

use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\DoctrineDbalStore;
use Vereinshafen\Core\Environment\DataDirectory;
use Vereinshafen\Core\SecondFactor\FactorCheck;
use Vereinshafen\Core\SecondFactor\RelyingParty;
use Vereinshafen\Core\SecondFactor\SecurityKeys;
use Vereinshafen\Core\Security\DummyPassword;
use Vereinshafen\Core\Settings\SecretBox;
use Vereinshafen\Core\Step\StepProgress;
use Vereinshafen\Core\Step\StepStatus;
use Vereinshafen\Core\Version;

/**
 * The page every request gets while installed.json holds another version than Version::CURRENT (HOST-04).
 * Everyone sees the notice with the administrator's login; only a request with the cookie that login set advances the update.
 * A newer installed version gets the refusal page and nothing runs.
 */
final class UpdatePage
{
    public const string COOKIE = 'vereinshafen_update';
    private const int COOKIE_SECONDS = 2 * 3600;
    public const string STEP_COOKIE = 'vereinshafen_update_step';
    private const int STEP_SECONDS = 300;
    public const string KEY_COOKIE = 'vereinshafen_update_key';
    private const int ATTEMPTS = 5;

    private readonly string $dataDir;
    private readonly int $now;

    /**
     * @param array<string, mixed> $config          the values of .env.local.php
     * @param int|null             $now             the time, null for the clock
     * @param int                  $throttleSeconds the interval of the limit of five failed logins from one address (as AUTH-02)
     */
    public function __construct(private readonly string $projectDir, private readonly array $config, ?int $now = null, private readonly int $throttleSeconds = 15 * 60)
    {
        $configured = $_SERVER['VEREINSHAFEN_DATA_DIR'] ?? $this->config['VEREINSHAFEN_DATA_DIR'] ?? '';
        $this->dataDir = DataDirectory::resolve(is_string($configured) ? $configured : '', $projectDir);
        $this->now = $now ?? time();
    }

    /**
     * @param array<string, mixed> $server  $_SERVER
     * @param array<string, mixed> $post    $_POST
     * @param array<string, mixed> $cookies $_COOKIE
     */
    public function handle(string $method, string $path, array $server, array $post, array $cookies): PlainResponse
    {
        $installed = (new InstalledVersion($this->dataDir))->read();
        if ($installed !== null && version_compare($installed, Version::CURRENT, '>')) {
            return $this->render('update_refused.html.php', 503, ['installed' => $installed]);
        }

        $cookie = $cookies[self::COOKIE] ?? null;
        if (is_string($cookie) && $this->validCookie($cookie, $this->adminHash(null))) {
            $update = new UpdateRun($this->projectDir, $this->config);
            $progress = $update->advance();

            return $update->finish($progress, $path) ?? $this->progress($progress);
        }

        $step = $cookies[self::STEP_COOKIE] ?? null;
        $passed = is_string($step) && $this->validCookie($step, $this->adminHash(null), 'step');
        if ($method !== 'POST') {
            return $passed ? $this->codeForm(null, str_contains((string) ($server['QUERY_STRING'] ?? ''), 'recovery=1'), $server) : $this->notice(null);
        }
        $address = self::key($this->clientAddress($server));
        $run = $this->dataDir . '/run';
        if (!is_dir($run) && !@mkdir($run, 0775, true) && !is_dir($run)) {
            return $this->notice('update_login_refused');
        }
        // One lock from the count to the record, so simultaneous logins cannot all pass the limit (in core__lock, as every lock).
        $url = $this->config['DATABASE_URL'] ?? '';
        $connection = DatabaseAccess::connect(is_string($url) ? $url : '');
        $lock = (new LockFactory(new DoctrineDbalStore($connection, ['db_table' => 'core__lock'])))->createLock('vereinshafen-update-login', 30, false);
        $deadline = microtime(true) + 10;
        while (!$lock->acquire(false)) {
            if (microtime(true) > $deadline) {
                $connection->close();

                return $this->notice('update_login_refused');
            }
            usleep(20000);
        }
        try {
            if (is_string($post['credential'] ?? null)) {
                return $this->checkKey($connection, $address, $passed, $post['credential'], $cookies[self::KEY_COOKIE] ?? null, $server, $path);
            }
            if (is_string($post['code'] ?? null)) {
                return $this->checkCode($connection, $address, $passed, $post['code'], $server, $path);
            }
            $login = $post['login'] ?? '';
            $password = $post['password'] ?? '';
            if (!is_string($login) || !is_string($password) || $login === '' || $password === '' || !$this->mayTry($address)) {
                return $this->notice('update_login_refused');
            }
            $hash = $this->adminHash($login);
            if ($hash === null) {
                // An unknown login costs the same time as a known one.
                DummyPassword::verify($password);
            }
            if ($hash === null || !password_verify($password, $hash)) {
                $this->recordFailure($address);

                return $this->notice('update_login_refused');
            }
            if ((new FactorCheck($connection, new SecretBox($this->secret()), new NativeClock()))->hasFactor('admin')) {
                // The failures stay until the code is right too.
                return $this->redirect($path, self::STEP_COOKIE, $this->cookieValue($hash, 'step', self::STEP_SECONDS), self::STEP_SECONDS, $server);
            }
            $this->clearFailures($address);
        } finally {
            $lock->release();
            $connection->close();
        }

        return $this->redirect($path, self::COOKIE, $this->cookieValue($hash), self::COOKIE_SECONDS, $server);
    }

    /** @param array<string, mixed> $server */
    private function checkCode(Connection $connection, string $address, bool $passed, string $code, array $server, string $path): PlainResponse
    {
        $hash = $this->adminHash(null);
        if (!$passed || $hash === null || !$this->mayTry($address)) {
            return $this->notice('update_login_refused');
        }
        $check = new FactorCheck($connection, new SecretBox($this->secret()), new NativeClock());
        $code = trim($code);
        if ($code === '' || !($check->checkCode('admin', $code) || $check->useRecoveryCode('admin', $code))) {
            $this->recordFailure($address);

            return $this->codeForm('update_code_refused', false, $server);
        }
        $this->clearFailures($address);

        return $this->redirect($path, self::COOKIE, $this->cookieValue($hash), self::COOKIE_SECONDS, $server);
    }

    /** The answer of the administrator's key against the request options of the signed cookie; a wrong one counts like a wrong code. */
    /** @param array<string, mixed> $server */
    private function checkKey(Connection $connection, string $address, bool $passed, string $credential, mixed $optionsCookie, array $server, string $path): PlainResponse
    {
        $hash = $this->adminHash(null);
        if (!$passed || $hash === null || !$this->mayTry($address)) {
            return $this->notice('update_login_refused');
        }
        $options = is_string($optionsCookie) ? $this->keyOptionsFrom($optionsCookie, $hash) : null;
        // The options serve once, also for a wrong answer (under the lock of the caller).
        if ($options === null || !$this->useOnce((string) $optionsCookie) || !$this->securityKeys($connection)->checkAssertion('admin', $options, $credential)) {
            $this->recordFailure($address);

            return $this->codeForm('update_key_refused', false, $server);
        }
        $this->clearFailures($address);

        return $this->redirect($path, self::COOKIE, $this->cookieValue($hash), self::COOKIE_SECONDS, $server);
    }

    /** Records the options cookie as used until it expires; false when it was used before. */
    private function useOnce(string $cookie): bool
    {
        $file = $this->dataDir . '/run/update-key-used.json';
        $json = @file_get_contents($file);
        $data = $json === false ? [] : json_decode($json, true);
        $used = [];
        foreach (is_array($data) ? $data : [] as $id => $expires) {
            if (is_int($expires) && $expires > $this->now) {
                $used[(string) $id] = $expires;
            }
        }
        $id = hash('sha256', $cookie);
        if (isset($used[$id])) {
            return false;
        }
        $used[$id] = $this->now + self::STEP_SECONDS;
        file_put_contents($file, json_encode($used), LOCK_EX);

        return true;
    }

    private function securityKeys(Connection $connection): SecurityKeys
    {
        $url = $this->config['APP_URL'] ?? $_SERVER['APP_URL'] ?? '';

        return new SecurityKeys($connection, RelyingParty::fromAppUrl(is_string($url) ? $url : ''), new NativeClock());
    }

    private function keyOptionsFrom(string $value, string $hash): ?string
    {
        [$payload, $expires, $signature] = explode('.', $value, 3) + [1 => '', 2 => ''];
        if (!ctype_digit($expires) || (int) $expires <= $this->now || !hash_equals($this->signature($expires, $hash, 'key:' . $payload), $signature)) {
            return null;
        }
        $json = base64_decode(strtr($payload, '-_', '+/'), true);

        return $json === false ? null : $json;
    }

    /** @param array<string, mixed> $server */
    private function isSecure(array $server): bool
    {
        $url = $this->config['APP_URL'] ?? $_SERVER['APP_URL'] ?? '';

        return (($server['HTTPS'] ?? '') !== '' && $server['HTTPS'] !== 'off') || (is_string($url) && str_starts_with(strtolower($url), 'https://'));
    }

    /** @param array<string, mixed> $server */
    private function redirect(string $path, string $name, string $value, int $seconds, array $server): PlainResponse
    {
        $secure = $this->isSecure($server);

        return new PlainResponse(303, [
            'Location' => $path,
            'Cache-Control' => 'no-store',
            'Set-Cookie' => sprintf('%s=%s; Path=/; Max-Age=%d; HttpOnly; SameSite=Lax%s', $name, $value, $seconds, $secure ? '; Secure' : ''),
        ], '');
    }

    /**
     * The code form; for an administrator with a key also the button for it, with fresh request options in a signed cookie.
     *
     * @param array<string, mixed> $server
     */
    private function codeForm(?string $error, bool $recovery, array $server): PlainResponse
    {
        $headers = ['Retry-After' => '60'];
        $variables = ['error' => $error, 'progress' => null, 'codeStep' => true, 'recovery' => $recovery];
        $nonce = null;
        $hash = $this->adminHash(null);
        $url = $this->config['DATABASE_URL'] ?? '';
        $connection = DatabaseAccess::connect(is_string($url) ? $url : '');
        try {
            $keys = $this->securityKeys($connection);
            $options = $hash !== null && $keys->hasKeys('admin') ? $keys->requestOptions('admin') : null;
            if ($options !== null) {
                $totp = (int) $connection->fetchOne('SELECT COUNT(*) FROM core__second_factor WHERE principal = ? AND kind = ?', ['admin', 'totp']) > 0;
                $nonce = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
                $variables += ['keyOptions' => $options, 'nonce' => $nonce, 'showCode' => $recovery || $totp];
                $payload = rtrim(strtr(base64_encode($options), '+/', '-_'), '=');
                $expires = (string) ($this->now + self::STEP_SECONDS);
                $headers['Set-Cookie'] = sprintf(
                    '%s=%s.%s.%s; Path=/; Max-Age=%d; HttpOnly; SameSite=Lax%s',
                    self::KEY_COOKIE,
                    $payload,
                    $expires,
                    $this->signature($expires, (string) $hash, 'key:' . $payload),
                    self::STEP_SECONDS,
                    $this->isSecure($server) ? '; Secure' : '',
                );
            }
        } finally {
            $connection->close();
        }

        return $this->render('update.html.php', 503, $variables, $headers, $nonce);
    }

    private function secret(): string
    {
        $secret = $this->config['APP_SECRET'] ?? $_SERVER['APP_SECRET'] ?? '';

        return is_string($secret) ? $secret : '';
    }

    private function notice(?string $error): PlainResponse
    {
        return $this->render('update.html.php', 503, ['error' => $error, 'progress' => null, 'codeStep' => false, 'recovery' => false], ['Retry-After' => '60']);
    }

    private function progress(StepProgress $progress): PlainResponse
    {
        $texts = InstallPage::texts($this->projectDir);
        $position = strtr($texts['schema_step'], ['%n%' => (string) min($progress->done + 1, $progress->total), '%m%' => (string) $progress->total]);

        return $this->render('update.html.php', 200, ['error' => null, 'codeStep' => false, 'recovery' => false, 'progress' => $progress, 'position' => $position, 'failed' => $progress->status === StepStatus::Failed]);
    }

    /**
     * @param array<string, mixed>  $variables
     * @param array<string, string> $headers
     */
    private function render(string $template, int $status, array $variables, array $headers = [], ?string $nonce = null): PlainResponse
    {
        $variables += ['keyOptions' => null, 'nonce' => null, 'showCode' => true];
        $texts = InstallPage::texts($this->projectDir);
        $stylesheet = InstallPage::stylesheet($this->projectDir);
        extract($variables, EXTR_SKIP);

        ob_start();
        require $this->projectDir . '/templates/install/' . $template;

        return new PlainResponse($status, ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store'] + $headers, (string) ob_get_clean(), $nonce);
    }

    /** The stored password hash of the administrator whose e-mail address is $login (null: the administrator), null if none. */
    private function adminHash(?string $login): ?string
    {
        $url = $this->config['DATABASE_URL'] ?? '';
        $connection = DatabaseAccess::connect(is_string($url) ? $url : '');
        try {
            $hash = $login === null
                ? $connection->fetchOne('SELECT password_hash FROM core__admin ORDER BY id')
                : $connection->fetchOne(
                    'SELECT password_hash FROM core__admin WHERE LOWER(email) = :login',
                    ['login' => mb_strtolower(trim($login))],
                );
        } finally {
            $connection->close();
        }

        return is_string($hash) ? $hash : null;
    }

    /** The throttle counts per client address and the administrator, whatever login was typed (there is one administrator). */
    private static function key(string $address): string
    {
        return hash('sha256', 'admin|' . $address);
    }

    /**
     * The client address as Request::getClientIp gives it: the forwarded address only from a trusted proxy.
     *
     * @param array<string, mixed> $server
     */
    private function clientAddress(array $server): string
    {
        $proxies = $this->config['TRUSTED_PROXIES'] ?? $_SERVER['TRUSTED_PROXIES'] ?? '';
        $before = [Request::getTrustedProxies(), Request::getTrustedHeaderSet()];
        try {
            Request::setTrustedProxies(is_string($proxies) && $proxies !== '' ? array_map(trim(...), explode(',', $proxies)) : [], Request::HEADER_X_FORWARDED_FOR);
            $request = new Request([], [], [], [], [], $server);

            return $request->getClientIp() ?? '';
        } finally {
            Request::setTrustedProxies($before[0], $before[1] & 63);
        }
    }

    private function cookieValue(string $hash, string $kind = 'update', int $seconds = self::COOKIE_SECONDS): string
    {
        $expires = (string) ($this->now + $seconds);

        return $expires . '.' . $this->signature($expires, $hash, $kind);
    }

    private function validCookie(string $value, ?string $hash, string $kind = 'update'): bool
    {
        [$expires, $signature] = explode('.', $value, 2) + [1 => ''];

        return $hash !== null && ctype_digit($expires) && (int) $expires > $this->now && hash_equals($this->signature($expires, $hash, $kind), $signature);
    }

    /** Covers the password hash, so a new password ends every cookie. */
    private function signature(string $expires, string $hash, string $kind): string
    {
        return hash_hmac('sha256', $kind . ':' . $expires . ':' . $hash, $this->secret());
    }

    private function mayTry(string $address): bool
    {
        return count($this->failures($address)) < self::ATTEMPTS;
    }

    private function recordFailure(string $address): void
    {
        $this->storeFailures($address, [...$this->failures($address), $this->now]);
    }

    private function clearFailures(string $address): void
    {
        $this->storeFailures($address, []);
    }

    /** @return list<int> the times of the failed logins of the address within the interval */
    private function failures(string $address): array
    {
        $all = $this->readFailures();

        return array_values(array_filter($all[$address] ?? [], fn(int $time): bool => $time > $this->now - $this->throttleSeconds));
    }

    /** @param list<int> $times */
    private function storeFailures(string $address, array $times): void
    {
        $all = $this->readFailures();
        $all[$address] = $times;
        $all = array_filter(array_map(fn(array $list): array => array_values(array_filter($list, fn(int $time): bool => $time > $this->now - $this->throttleSeconds)), $all));
        $file = $this->dataDir . '/run/update-login.json';
        if (!is_dir($this->dataDir . '/run') && !@mkdir($this->dataDir . '/run', 0775, true) && !is_dir($this->dataDir . '/run')) {
            return;
        }
        file_put_contents($file, json_encode($all), LOCK_EX);
    }

    /** @return array<string, list<int>> */
    private function readFailures(): array
    {
        $json = @file_get_contents($this->dataDir . '/run/update-login.json');
        $data = $json === false ? [] : json_decode($json, true);
        $result = [];
        foreach (is_array($data) ? $data : [] as $address => $times) {
            if (is_array($times)) {
                $result[(string) $address] = array_values(array_filter($times, is_int(...)));
            }
        }

        return $result;
    }
}
