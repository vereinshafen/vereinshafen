<?php

namespace Vereinshafen\Core\Security;

/**
 * Records every password the security code of the core verifies against a hash, then verifies it as PHP does.
 * Defined before any test runs, so calls from this namespace reach it instead of the function of PHP.
 */
function password_verify(string $password, string $hash): bool
{
    \Vereinshafen\Core\Tests\Security\LoginTest::$verified[] = $password;
    $verify = 'password_verify';

    return $verify($password, $hash);
}

namespace Vereinshafen\Core\Tests\Security;

use PHPUnit\Framework\Attributes\Test;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;

final class LoginTest extends WebTestCase
{
    /** The user name the administrator had before the login by e-mail address. */
    private const string FORMER_USERNAME = 'vorstand';

    /** @var list<string> the passwords verified against a hash since the last reset */
    public static array $verified = [];

    #[Test]
    public function AUTH_01_LoginAndLogout(): void
    {
        $client = self::createClient();
        // Failed logins of earlier tests would count against the same address.
        if ($client->getContainer()->has('cache.rate_limiter')) {
            $limits = $client->getContainer()->get('cache.rate_limiter');
            self::assertInstanceOf(CacheItemPoolInterface::class, $limits);
            $limits->clear();
        }
        AdminFixture::create($client);

        $logins = [
            'e-mail address' => AdminFixture::EMAIL,
            'e-mail address in other case with spaces' => '  ' . strtoupper(AdminFixture::EMAIL) . ' ',
        ];
        foreach ($logins as $kind => $login) {
            $dashboard = LoginForm::submit($client, $login, AdminFixture::PASSWORD);
            self::assertRouteSame('core_dashboard', [], 'Login with the ' . $kind . ' did not reach the dashboard.');
            self::assertResponseStatusCodeSame(200);

            $logout = $dashboard->filter('form[action$="/logout"]');
            self::assertCount(1, $logout, 'The dashboard offers no logout form.');
            $client->submit($logout->form());
            LoginForm::followRedirects($client);
            self::assertRouteSame('core_login');

            $client->request('GET', '/');
            self::assertResponseRedirects('/login', null, 'The session survived the logout.');
        }

        $refused = [
            'former user name' => [self::FORMER_USERNAME, AdminFixture::PASSWORD],
            'wrong password' => [AdminFixture::EMAIL, 'ein-falsches-Passwort'],
        ];
        foreach ($refused as $kind => [$login, $password]) {
            $error = self::refusal($client, $login, $password);
            self::assertNotSame('', $error, 'The login page shows no error for the ' . $kind . '.');
            self::assertStringNotContainsString('Invalid credentials', $error, 'The error is not German.');
            self::assertStringContainsString('E-Mail-Adresse', $error, 'The error does not name the e-mail address.');
            self::assertStringNotContainsString('Benutzername', $error, 'The error still names a user name.');

            $client->request('GET', '/');
            self::assertResponseRedirects('/login', null, 'The ' . $kind . ' logged in.');
        }
    }

    #[Test]
    public function SEC_02_UnknownAddressChecksAPassword(): void
    {
        $client = self::createClient();
        if ($client->getContainer()->has('cache.rate_limiter')) {
            $limits = $client->getContainer()->get('cache.rate_limiter');
            self::assertInstanceOf(CacheItemPoolInterface::class, $limits);
            $limits->clear();
        }
        AdminFixture::create($client);
        $password = 'ein-Passwort-' . bin2hex(random_bytes(4));

        self::$verified = [];
        $error = self::refusal($client, 'niemand@example.org', $password);

        self::assertNotSame('', $error, 'The login with an unknown address shows no error.');
        self::assertContains($password, self::$verified, 'The login with an unknown address was refused without checking the password against a hash.');
    }

    /** Submits the login form, which must be refused; returns the error the login page shows. */
    private static function refusal(KernelBrowser $client, string $login, string $password): string
    {
        $page = LoginForm::submit($client, $login, $password);
        self::assertRouteSame('core_login');
        $error = $page->filter('.alert-danger, [role="alert"], .invalid-feedback');

        return $error->count() === 0 ? '' : trim($error->text());
    }
}
