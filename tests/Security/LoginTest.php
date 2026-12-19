<?php

namespace Vereinshafen\Core\Tests\Security;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Tests\Support\AdminFixture;

final class LoginTest extends WebTestCase
{
    #[Test]
    public function AUTH_01_LoginAndLogout(): void
    {
        $client = self::createClient();
        AdminFixture::create($client);

        foreach (['user name' => AdminFixture::USERNAME, 'e-mail address' => AdminFixture::EMAIL] as $kind => $login) {
            $dashboard = self::logIn($client, $login, AdminFixture::PASSWORD);
            self::assertRouteSame('core_dashboard', [], 'Login with the '.$kind.' did not reach the dashboard.');
            self::assertResponseStatusCodeSame(200);

            $logout = $dashboard->filter('form[action$="/logout"]');
            self::assertCount(1, $logout, 'The dashboard offers no logout form.');
            $client->submit($logout->form());
            self::followRedirects($client);
            self::assertRouteSame('core_login');

            $client->request('GET', '/');
            self::assertResponseRedirects('/login', null, 'The session survived the logout.');
        }

        $page = self::logIn($client, AdminFixture::USERNAME, 'ein-falsches-Passwort');
        self::assertRouteSame('core_login');
        $error = $page->filter('.alert-danger, [role="alert"], .invalid-feedback');
        self::assertGreaterThan(0, $error->count(), 'The login page shows no error.');
        self::assertNotSame('', trim($error->text()));
        self::assertStringNotContainsString('Invalid credentials', $page->html(), 'The error is not German.');

        $client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    private static function logIn(KernelBrowser $client, string $login, string $password): Crawler
    {
        $page = $client->request('GET', '/login');
        self::assertResponseStatusCodeSame(200);
        $form = $page->filter('input[name="_username"]')->closest('form');
        self::assertNotNull($form, 'The login page has no login form.');

        $client->submit($form->form(), ['_username' => $login, '_password' => $password]);

        return self::followRedirects($client);
    }

    /** Follows at most a few redirects, so a redirect loop fails instead of hanging. */
    private static function followRedirects(KernelBrowser $client): Crawler
    {
        $crawler = $client->getCrawler();
        for ($hops = 0; $client->getResponse()->isRedirection(); ++$hops) {
            self::assertLessThan(5, $hops, 'Too many redirects.');
            $crawler = $client->followRedirect();
        }

        return $crawler;
    }
}
