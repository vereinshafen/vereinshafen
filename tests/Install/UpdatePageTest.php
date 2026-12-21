<?php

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

    /** @return iterable<string, array{string}> */
    public static function cases(): iterable
    {
        yield 'no login' => ['no login'];
        yield 'wrong password' => ['wrong password'];
        yield "member's account" => ["member's account"];
        yield 'throttled' => ['throttled'];
        yield 'by user name' => ['by user name'];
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
            foreach ([AdminFixture::USERNAME, AdminFixture::EMAIL] as $login) {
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
                self::assertNull(self::cookie($this->logInOn($page, AdminFixture::USERNAME, 'ein-falsches-Passwort')));
            }
            $response = $this->logInOn($page, AdminFixture::USERNAME, AdminFixture::PASSWORD);
            self::assertNull(self::cookie($response), 'The sixth attempt within the interval is not refused.');
            $this->assertNothingRan($before);

            $later = $this->page($now + self::THROTTLE_SECONDS + 1);
            self::assertNotNull(self::cookie($this->logInOn($later, AdminFixture::USERNAME, AdminFixture::PASSWORD)), 'The login is still refused after the interval.');

            return;
        }

        $login = $case === 'by e-mail address' ? AdminFixture::EMAIL : AdminFixture::USERNAME;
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

    private function page(int $now): UpdatePage
    {
        return new UpdatePage(dirname(__DIR__, 2), $this->config, $now, self::THROTTLE_SECONDS);
    }

    private function get(UpdatePage $page, ?string $cookie = null): PlainResponse
    {
        return $page->handle('GET', '/', self::server('GET', '/'), [], $cookie === null ? [] : [self::COOKIE => $cookie]);
    }

    /** Fills the login form of the notice with the login and the password and sends it. */
    private function logInOn(UpdatePage $page, string $login, string $password): PlainResponse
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

        return $page->handle('POST', $path, self::server('POST', $path), $values, []);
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
