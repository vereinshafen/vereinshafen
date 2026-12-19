<?php

namespace Vereinshafen\Core\Tests\Security;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;

final class LoginTest extends WebTestCase
{
    #[Test]
    public function AUTH_01_LoginAndLogout(): void
    {
        $client = self::createClient();
        AdminFixture::create($client);

        foreach (['user name' => AdminFixture::USERNAME, 'e-mail address' => AdminFixture::EMAIL] as $kind => $login) {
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

        $page = LoginForm::submit($client, AdminFixture::USERNAME, 'ein-falsches-Passwort');
        self::assertRouteSame('core_login');
        $error = $page->filter('.alert-danger, [role="alert"], .invalid-feedback');
        self::assertGreaterThan(0, $error->count(), 'The login page shows no error.');
        self::assertNotSame('', trim($error->text()));
        self::assertStringNotContainsString('Invalid credentials', $page->html(), 'The error is not German.');

        $client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }
}
