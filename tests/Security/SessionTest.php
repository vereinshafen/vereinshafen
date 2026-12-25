<?php

namespace Vereinshafen\Core\Tests\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bridge\PhpUnit\ClockMock;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Storage\NativeSessionStorageFactory;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;

/** The session ends when idle (SEC-12), and its cookie carries the protections of SEC-14. */
final class SessionTest extends WebTestCase
{
    private const int IDLE_LIMIT = 7200;

    #[Test]
    public function SEC_12_IdleSessionEnds(): void
    {
        // The session and its listener run on a mocked clock that stands still until the test moves it.
        ClockMock::withClockMock(true);
        try {
            $client = self::createClient();
            AdminFixture::logIn($client);
            self::assertTrue(LoginForm::isLoggedIn($client), 'The administrator is not logged in.');

            ClockMock::sleep(self::IDLE_LIMIT - 1);
            self::assertTrue(LoginForm::isLoggedIn($client), 'A session used just under two hours ago has ended.');

            ClockMock::sleep(self::IDLE_LIMIT + 1);
            $client->request('GET', '/');
            self::assertResponseStatusCodeSame(302);
            self::assertStringContainsString('/login', (string) $client->getResponse()->headers->get('Location'), 'A session used more than two hours ago does not lead to the login.');
            self::assertFalse(LoginForm::isLoggedIn($client), 'A session used more than two hours ago is still logged in.');
        } finally {
            ClockMock::withClockMock(false);
        }
    }

    /** @return iterable<string, array{string, bool}> APP_URL and whether the cookie is Secure */
    public static function addresses(): iterable
    {
        yield 'https' => ['https://club.example', true];
        yield 'http' => ['http://localhost', false];
        yield 'https with a port' => ['https://club.example:8443', true];
    }

    #[Test]
    #[DataProvider('addresses')]
    public function SEC_14_SecureFollowsAppUrl(string $appUrl, bool $secure): void
    {
        self::assertSame($secure, self::cookieParams($appUrl)['secure'], sprintf('The session cookie for APP_URL %s has the wrong Secure flag.', $appUrl));
    }

    #[Test]
    public function SEC_14_HttpOnlyAndSameSite(): void
    {
        $params = self::cookieParams('https://club.example');
        self::assertTrue($params['httponly'], 'The session cookie is readable by scripts.');
        self::assertSame('lax', strtolower((string) $params['samesite']), 'The session cookie is not SameSite=Lax.');
    }

    /**
     * The cookie settings the session of a request over http takes, as behind
     * a front without TRUSTED_PROXIES, with this APP_URL. The test environment
     * keeps sessions in a mock storage, so the native one is built from the
     * compiled options; told the request is over http, it decides nothing itself.
     *
     * @return array{lifetime: int, path: string, domain: string, secure: bool, httponly: bool, samesite: string}
     */
    private static function cookieParams(string $appUrl): array
    {
        $before = [$_SERVER['APP_URL'] ?? null, $_ENV['APP_URL'] ?? null];
        $_SERVER['APP_URL'] = $_ENV['APP_URL'] = $appUrl;
        try {
            self::bootKernel();
            $options = self::getContainer()->getParameter('session.storage.options');
            self::assertIsArray($options);
            (new NativeSessionStorageFactory($options, null, null, true))->createStorage(Request::create('http://club.example/'));

            return session_get_cookie_params();
        } finally {
            self::ensureKernelShutdown();
            unset($_SERVER['APP_URL'], $_ENV['APP_URL']);
            if ($before[0] !== null) {
                $_SERVER['APP_URL'] = $before[0];
            }
            if ($before[1] !== null) {
                $_ENV['APP_URL'] = $before[1];
            }
        }
    }
}
