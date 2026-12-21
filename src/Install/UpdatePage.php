<?php

namespace Vereinshafen\Core\Install;

use Vereinshafen\Core\Environment\DataDirectory;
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
        if (is_string($cookie) && $this->validCookie($cookie)) {
            $update = new UpdateRun($this->projectDir, $this->config);
            $progress = $update->advance();

            return $update->finish($progress, $path) ?? $this->progress($progress);
        }

        if ($method !== 'POST') {
            return $this->notice(null);
        }
        $login = $post['login'] ?? '';
        $password = $post['password'] ?? '';
        $address = is_string($server['REMOTE_ADDR'] ?? null) ? $server['REMOTE_ADDR'] : '';
        if (!is_string($login) || !is_string($password) || $login === '' || $password === '' || !$this->mayTry($address)) {
            return $this->notice('update_login_refused');
        }
        if (!$this->isAdministrator($login, $password)) {
            $this->recordFailure($address);

            return $this->notice('update_login_refused');
        }
        $this->clearFailures($address);
        $secure = ($server['HTTPS'] ?? '') !== '' && $server['HTTPS'] !== 'off';

        return new PlainResponse(303, [
            'Location' => $path,
            'Cache-Control' => 'no-store',
            'Set-Cookie' => sprintf('%s=%s; Path=/; Max-Age=%d; HttpOnly; SameSite=Lax%s', self::COOKIE, $this->cookieValue(), self::COOKIE_SECONDS, $secure ? '; Secure' : ''),
        ], '');
    }

    private function notice(?string $error): PlainResponse
    {
        return $this->render('update.html.php', 503, ['error' => $error, 'progress' => null], ['Retry-After' => '60']);
    }

    private function progress(StepProgress $progress): PlainResponse
    {
        $texts = InstallPage::texts($this->projectDir);
        $position = strtr($texts['schema_step'], ['%n%' => (string) min($progress->done + 1, $progress->total), '%m%' => (string) $progress->total]);

        return $this->render('update.html.php', 200, ['error' => null, 'progress' => $progress, 'position' => $position, 'failed' => $progress->status === StepStatus::Failed]);
    }

    /**
     * @param array<string, mixed>  $variables
     * @param array<string, string> $headers
     */
    private function render(string $template, int $status, array $variables, array $headers = []): PlainResponse
    {
        $texts = InstallPage::texts($this->projectDir);
        $stylesheet = InstallPage::stylesheet($this->projectDir);
        extract($variables, EXTR_SKIP);

        ob_start();
        require $this->projectDir . '/templates/install/' . $template;

        return new PlainResponse($status, ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store'] + $headers, (string) ob_get_clean());
    }

    private function isAdministrator(string $login, string $password): bool
    {
        $url = $this->config['DATABASE_URL'] ?? '';
        $connection = DatabaseAccess::connect(is_string($url) ? $url : '');
        try {
            $hash = $connection->fetchOne(
                'SELECT password_hash FROM core__admin WHERE LOWER(username) = :login OR LOWER(email) = :login',
                ['login' => mb_strtolower(trim($login))],
            );
        } finally {
            $connection->close();
        }

        return is_string($hash) && password_verify($password, $hash);
    }

    private function cookieValue(): string
    {
        $expires = (string) ($this->now + self::COOKIE_SECONDS);

        return $expires . '.' . $this->signature($expires);
    }

    private function validCookie(string $value): bool
    {
        [$expires, $signature] = explode('.', $value, 2) + [1 => ''];

        return ctype_digit($expires) && (int) $expires > $this->now && hash_equals($this->signature($expires), $signature);
    }

    private function signature(string $expires): string
    {
        $secret = $this->config['APP_SECRET'] ?? $_SERVER['APP_SECRET'] ?? '';

        return hash_hmac('sha256', 'update:' . $expires, is_string($secret) ? $secret : '');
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
