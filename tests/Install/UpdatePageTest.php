<?php

namespace Vereinshafen\Core\Install;

/**
 * Records every password the update page verifies against a hash (in the file UpdatePageTest::$checks names, when
 * set), then verifies it as PHP does. Defined before any test runs, so calls from this namespace reach it.
 */
function password_verify(string $password, string $hash): bool
{
    $checks = \Vereinshafen\Core\Tests\Install\UpdatePageTest::$checks;
    if ($checks !== null) {
        file_put_contents($checks, "checked\n", FILE_APPEND | LOCK_EX);
    }
    $verify = 'password_verify';

    return $verify($password, $hash);
}

namespace Vereinshafen\Core\Tests\Install;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Install\PlainResponse;
use Vereinshafen\Core\Install\UpdatePage;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\LoginTestCase;

/**
 * The update page while installed.json holds an older version: the administrator (from LoginTestCase) logs in on it,
 * a member with a login of the module "login" exists to show that a member's account does not start the update.
 */
final class UpdatePageTest extends LoginTestCase
{
    private const string COOKIE = 'vereinshafen_update';
    private const string CLIENT = '203.0.113.7';
    private const string MEMBER_EMAIL = 'svea@example.org';
    private const string OLD_VERSION = '0.0.1';
    private const int THROTTLE_SECONDS = 60;
    private const int FAILED_ATTEMPTS = 5;
    private const int COOKIE_SECONDS = 2 * 3600;
    private const string PROXY = '10.0.0.1';
    private const int SIMULTANEOUS_LOGINS = 12;
    /** Deadline for the forked logins to start and to end. */
    private const int FORK_SECONDS = 30;

    /** File that records each password check of the update page; null records nothing. */
    public static ?string $checks = null;

    /** @var array<string, mixed> */
    private array $config = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->config = [
            'DATABASE_URL' => self::databaseUrl(),
            'APP_SECRET' => 'a-secret-of-the-update-page-test',
            'VEREINSHAFEN_DATA_DIR' => self::dataDir(),
        ];
        file_put_contents(self::dataDir() . '/installed.json', json_encode(['version' => self::OLD_VERSION]));
        $this->storeLoginMember('Svea', 'Ankerberg', self::MEMBER_EMAIL);
    }

    protected function tearDown(): void
    {
        if (self::$checks !== null && is_file(self::$checks)) {
            unlink(self::$checks);
        }
        self::$checks = null;
        parent::tearDown();
    }

    /** @return iterable<string, array{string}> */
    public static function cases(): iterable
    {
        yield 'no login' => ['no login'];
        yield 'wrong password' => ['wrong password'];
        yield "member's account" => ["member's account"];
        yield 'throttled' => ['throttled'];
        yield 'by e-mail address' => ['by e-mail address'];
        yield 'forged cookie' => ['forged cookie'];
        yield 'expired cookie' => ['expired cookie'];
    }

    #[Test]
    #[DataProvider('cases')]
    public function HOST_04_OnlyTheAdministratorStarts(string $case): void
    {
        $now = time();
        $page = $this->page($now);
        $before = $this->runState();

        if ($case === 'no login') {
            $response = $this->get($page);
            self::assertSame(503, $response->status, $response->body);
            self::assertNotNull(self::header($response, 'Retry-After'), 'The notice has no Retry-After.');
            self::assertNull(self::cookie($response), 'The notice sets the cookie of the update.');
            $this->assertNothingRan($before);

            return;
        }

        if ($case === 'wrong password') {
            foreach ([AdminFixture::EMAIL] as $login) {
                $response = $this->logInOn($page, $login, 'ein-falsches-Passwort');
                self::assertNull(self::cookie($response), sprintf('A wrong password for "%s" sets the cookie of the update.', $login));
                $this->assertNothingRan($before);
            }

            return;
        }

        if ($case === "member's account") {
            $response = $this->logInOn($page, self::MEMBER_EMAIL, self::MEMBER_PASSWORD);
            self::assertNull(self::cookie($response), "A member's login sets the cookie of the update.");
            $this->assertNothingRan($before);

            return;
        }

        if ($case === 'throttled') {
            for ($i = 0; $i < self::FAILED_ATTEMPTS; ++$i) {
                self::assertNull(self::cookie($this->logInOn($page, AdminFixture::EMAIL, 'ein-falsches-Passwort')));
            }
            $response = $this->logInOn($page, AdminFixture::EMAIL, AdminFixture::PASSWORD);
            self::assertNull(self::cookie($response), 'The sixth attempt within the interval is not refused.');
            $this->assertNothingRan($before);

            $later = $this->page($now + self::THROTTLE_SECONDS + 1);
            self::assertNotNull(self::cookie($this->logInOn($later, AdminFixture::EMAIL, AdminFixture::PASSWORD)), 'The login is still refused after the interval.');

            return;
        }

        $login = AdminFixture::EMAIL;
        $cookie = self::cookie($this->logInOn($page, $login, AdminFixture::PASSWORD));
        self::assertNotNull($cookie, sprintf('The administrator\'s login by "%s" sets no cookie.', $login));
        $started = $this->runState();

        if ($case === 'forged cookie' || $case === 'expired cookie') {
            if ($case === 'forged cookie') {
                $last = substr($cookie, -1);
                $forged = substr($cookie, 0, -1) . ($last === 'a' ? 'b' : 'a');
                $response = $this->get($page, $forged);
            } else {
                $response = $this->get($this->page($now + self::COOKIE_SECONDS + 60), $cookie);
            }
            self::assertSame(503, $response->status, 'A request with the ' . $case . ' is not answered with the notice.');
            $this->assertNothingRan($started);

            return;
        }

        // Each later request with the cookie advances the update by a step.
        $this->get($page, $cookie);
        $first = $this->runState();
        self::assertNotSame($started, $first, 'The request with the cookie ran no step.');
        $this->get($page, $cookie);
        self::assertNotSame($first, $this->runState(), 'The next request with the cookie did not continue the update.');
    }

    #[Test]
    public function SEC_02_FailuresCountPerClientAndAdministrator(): void
    {
        $page = $this->page(time());
        $before = $this->runState();
        $variants = [
            strtoupper(AdminFixture::EMAIL),
            ucfirst(AdminFixture::EMAIL),
            'vörstand@example.org',
            'vorständ@exámple.org',
            'ｖｏｒｓｔａｎｄ@example.org',
        ];
        self::assertCount(self::FAILED_ATTEMPTS, $variants);

        foreach ($variants as $login) {
            self::assertNull(self::cookie($this->logInOn($page, $login, 'ein-falsches-Passwort')), sprintf('A wrong password for "%s" sets the cookie of the update.', $login));
        }

        $response = $this->logInOn($page, AdminFixture::EMAIL, AdminFixture::PASSWORD);
        self::assertNull(self::cookie($response), 'The sixth attempt after failures with variants of the address is not refused.');
        $this->assertNothingRan($before);
    }

    #[Test]
    public function SEC_02_SimultaneousFailuresAreCounted(): void
    {
        $page = $this->page(time());
        $scratch = sys_get_temp_dir() . '/vereinshafen-update-burst-' . bin2hex(random_bytes(6));
        $checks = self::$checks = $scratch . '-checks';
        $go = $scratch . '-go';
        [$path, $values] = $this->loginForm($page, AdminFixture::EMAIL, 'ein-falsches-Passwort');

        $children = [];
        try {
            for ($i = 0; $i < self::SIMULTANEOUS_LOGINS; ++$i) {
                $child = pcntl_fork();
                self::assertNotSame(-1, $child, 'No process could be forked.');
                if ($child === 0) {
                    try {
                        $deadline = microtime(true) + self::FORK_SECONDS;
                        while (!is_file($go) && microtime(true) < $deadline) {
                            usleep(1000);
                            clearstatcache();
                        }
                        $page->handle('POST', $path, self::server('POST', $path), $values, []);
                    } finally {
                        // No destructor may close the connections this process shares with the test.
                        posix_kill(posix_getpid(), SIGKILL);
                    }
                }
                $children[] = $child;
            }
            touch($go);
            self::waitForChildren($children);
            $children = [];
        } finally {
            foreach ($children as $child) {
                posix_kill($child, SIGKILL);
                pcntl_waitpid($child, $status);
            }
            if (is_file($go)) {
                unlink($go);
            }
        }

        $checked = is_file($checks) ? count(file($checks) ?: []) : 0;
        self::assertLessThanOrEqual(self::FAILED_ATTEMPTS, $checked, sprintf('%d simultaneous logins checked the password %d times.', self::SIMULTANEOUS_LOGINS, $checked));
        self::assertNull(self::cookie($this->logInOn($page, AdminFixture::EMAIL, AdminFixture::PASSWORD)), 'After the simultaneous failures the right password is not refused.');
    }

    #[Test]
    public function SEC_02_ClientAddressFollowsTrustedProxies(): void
    {
        $trusted = $this->page(time(), ['TRUSTED_PROXIES' => self::PROXY]);
        for ($i = 0; $i < self::FAILED_ATTEMPTS; ++$i) {
            $this->logInOn($trusted, AdminFixture::EMAIL, 'ein-falsches-Passwort', self::forwardedFor('198.51.100.1'));
        }
        $other = $this->logInOn($trusted, AdminFixture::EMAIL, AdminFixture::PASSWORD, self::forwardedFor('198.51.100.2'));
        self::assertNotNull(self::cookie($other), 'Failures of one client behind the trusted proxy block another client.');

        // Without trusted proxies the forwarded address is the client's own word: the client is the proxy itself.
        $untrusted = $this->page(time());
        for ($i = 0; $i < self::FAILED_ATTEMPTS; ++$i) {
            $this->logInOn($untrusted, AdminFixture::EMAIL, 'ein-falsches-Passwort', self::forwardedFor('198.51.100.' . (10 + $i)));
        }
        $forged = $this->logInOn($untrusted, AdminFixture::EMAIL, AdminFixture::PASSWORD, self::forwardedFor('198.51.100.99'));
        self::assertNull(self::cookie($forged), 'Without trusted proxies a forwarded address escapes the limit.');
    }

    #[Test]
    public function SEC_02_CookieIsSecureWithHttpsAddress(): void
    {
        $page = $this->page(time(), ['APP_URL' => 'https://verein.example']);

        $response = $this->logInOn($page, AdminFixture::EMAIL, AdminFixture::PASSWORD);

        self::assertNotNull(self::cookie($response), 'The administrator\'s login sets no cookie.');
        self::assertMatchesRegularExpression('/;\s*secure(;|$)/i', (string) self::header($response, 'Set-Cookie'), 'The cookie of the update lacks Secure.');
    }

    /**
     * Waits for the forked processes to end, with a deadline.
     *
     * @param list<int> $children
     */
    private static function waitForChildren(array $children): void
    {
        $deadline = microtime(true) + self::FORK_SECONDS;
        while ($children !== []) {
            foreach ($children as $index => $child) {
                if (pcntl_waitpid($child, $status, WNOHANG) !== 0) {
                    unset($children[$index]);
                }
            }
            if ($children !== [] && microtime(true) > $deadline) {
                self::fail(sprintf('%d forked logins did not end within %d seconds.', count($children), self::FORK_SECONDS));
            }
            usleep(10000);
        }
    }

    /** @return array<string, string> */
    private static function forwardedFor(string $client): array
    {
        return ['REMOTE_ADDR' => self::PROXY, 'HTTP_X_FORWARDED_FOR' => $client];
    }

    /** @param array<string, mixed> $config added to the configuration of the test */
    private function page(int $now, array $config = []): UpdatePage
    {
        return new UpdatePage(dirname(__DIR__, 2), $config + $this->config, $now, self::THROTTLE_SECONDS);
    }

    private function get(UpdatePage $page, ?string $cookie = null): PlainResponse
    {
        return $page->handle('GET', '/', self::server('GET', '/'), [], $cookie === null ? [] : [self::COOKIE => $cookie]);
    }

    /**
     * Fills the login form of the notice with the login and the password and sends it.
     *
     * @param array<string, string> $server added to the server variables of the request
     */
    private function logInOn(UpdatePage $page, string $login, string $password, array $server = []): PlainResponse
    {
        [$path, $values] = $this->loginForm($page, $login, $password);

        return $page->handle('POST', $path, $server + self::server('POST', $path), $values, []);
    }

    /**
     * The address and the values of the login form of the notice, filled with the login and the password.
     *
     * @return array{string, array<string, mixed>}
     */
    private function loginForm(UpdatePage $page, string $login, string $password): array
    {
        $notice = $this->get($page);
        $passwords = (new Crawler($notice->body, 'http://localhost/'))->filter('form input[type="password"]');
        self::assertCount(1, $passwords, 'The notice has no login form.');
        $formNode = $passwords->closest('form');
        self::assertNotNull($formNode);
        $form = $formNode->form();
        $values = $form->getPhpValues();
        $logins = $formNode->filter('input:not([type]), input[type="text"], input[type="email"]');
        self::assertCount(1, $logins, 'The login form has no field for the user name or e-mail address.');
        $values[(string) $logins->attr('name')] = $login;
        $values[(string) $passwords->attr('name')] = $password;
        $path = (string) (parse_url($form->getUri(), PHP_URL_PATH) ?: '/');

        return [$path, $values];
    }

    /** @return array<string, mixed> */
    private static function server(string $method, string $path): array
    {
        return [
            'REQUEST_METHOD' => $method,
            'REQUEST_URI' => $path,
            'REMOTE_ADDR' => self::CLIENT,
            'HTTP_HOST' => 'localhost',
            'SERVER_NAME' => 'localhost',
            'SERVER_PORT' => '80',
        ];
    }

    private static function header(PlainResponse $response, string $name): ?string
    {
        foreach ($response->headers as $key => $value) {
            if (strcasecmp($key, $name) === 0) {
                return $value;
            }
        }

        return null;
    }

    /** The value of the cookie of the update the answer sets, null when it sets none. */
    private static function cookie(PlainResponse $response): ?string
    {
        $header = self::header($response, 'Set-Cookie');
        if ($header === null || preg_match('/(?:^|[\s,;])' . self::COOKIE . '=([^;,\s]+)/', $header, $match) !== 1) {
            return null;
        }

        return urldecode($match[1]);
    }

    /** The stored state of the update run and the installed version; changes when a step runs. */
    private function runState(): string
    {
        $state = self::dataDir() . '/run/update.json';

        return (is_file($state) ? (string) file_get_contents($state) : '') . '|' . (string) file_get_contents(self::dataDir() . '/installed.json');
    }

    private function assertNothingRan(string $before): void
    {
        self::assertSame($before, $this->runState(), 'A step of the update ran.');
    }
}
