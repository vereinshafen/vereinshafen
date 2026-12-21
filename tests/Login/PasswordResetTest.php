<?php

namespace Vereinshafen\Core\Tests\Login;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\LoginTestCase;

final class PasswordResetTest extends LoginTestCase
{
    use ClockSensitiveTrait;

    private const string EMAIL = 'svea@example.org';
    private const string OTHER_EMAIL = 'jan@example.org';
    private const string NEW_PASSWORD = 'ein-neues-langes-Passwort';
    private const string LINK_PREFIX = '/login/reset/';
    private const int HOUR = 3600;

    #[Test]
    public function IAM_05_LinkSetsNewPassword(): void
    {
        self::saveMailSettings();
        self::mockTime();
        $this->switchMemberLogin(true);
        $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL);
        $this->storeLoginMember('Jan', 'Brandt', self::OTHER_EMAIL);

        $this->requestReset(self::EMAIL);
        $link = self::mailedLink(self::EMAIL, self::LINK_PREFIX);
        $this->setPasswordWith($link, self::NEW_PASSWORD);
        self::assertResponseRedirects('/login');

        $this->logIn(self::EMAIL, self::NEW_PASSWORD);
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The new password does not log in.');
        $this->logIn(self::EMAIL);
        self::assertFalse(LoginForm::isLoggedIn($this->client), 'The old password still logs in.');

        // Another address, as the requests for one address are limited.
        $this->requestReset(self::OTHER_EMAIL);
        $link = self::mailedLink(self::OTHER_EMAIL, self::LINK_PREFIX);
        self::advance(self::HOUR - 60);
        $this->client->restart();
        self::assertSame(2, self::passwordFields($this->client->request('GET', $link))->count(), 'The link is refused within one hour.');
        self::advance(120);
        $this->client->restart();
        self::assertSame(0, self::passwordFields($this->client->request('GET', $link))->count(), 'The link still works after one hour.');
    }

    /** @return iterable<string, array{string}> */
    public static function hiddenAddresses(): iterable
    {
        yield 'unknown address' => ['unknown'];
        yield 'member who may not log in' => ['no right'];
        yield "the administrator's address" => ['administrator'];
    }

    #[Test]
    #[DataProvider('hiddenAddresses')]
    public function IAM_05_DoesNotRevealAddress(string $case): void
    {
        self::saveMailSettings();
        $this->switchMemberLogin(true);
        $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL);
        $address = 'niemand@example.org';
        if ($case === 'no right') {
            $address = self::OTHER_EMAIL;
            $this->storeLoginMember('Jan', 'Brandt', $address, withRole: false);
        } elseif ($case === 'administrator') {
            // A member who may log in has the administrator's address.
            $address = AdminFixture::EMAIL;
            $this->storeLoginMember('Vera', 'Kielholt', $address);
        }

        $expected = self::answer($this->requestReset(self::EMAIL), self::EMAIL);
        $mails = self::mailIds();
        self::assertCount(1, $mails, 'The member who may log in got no mail.');

        $status = $this->client->getResponse()->getStatusCode();
        $answer = self::answer($this->requestReset($address), $address);
        self::assertSame($status, $this->client->getResponse()->getStatusCode());
        self::assertSame($expected, $answer, 'The page answers differently.');
        self::assertSame($mails, self::mailIds(), 'A mail was queued.');
    }

    /** Requests a new password for the address on the page linked from the login page; returns the answer. */
    private function requestReset(string $address): Crawler
    {
        $this->client->restart();
        $login = $this->client->request('GET', '/login');
        $links = $login->filter('a')->reduce(static fn(Crawler $link): bool => str_contains($link->text(), 'Passwort vergessen'));
        self::assertCount(1, $links, 'The login page has no link "Passwort vergessen".');
        $page = $this->client->click($links->link());
        self::assertResponseStatusCodeSame(200);

        $fields = $page->filter('form input[type="email"], form input[name*="email"]');
        self::assertGreaterThan(0, $fields->count(), 'The page has no address field.');
        $formNode = $fields->first()->closest('form');
        self::assertNotNull($formNode);
        $this->client->submit($formNode->form(), [(string) $fields->first()->attr('name') => $address]);

        return LoginForm::followRedirects($this->client);
    }

    /** The text of the answer without the address, which the page may repeat. */
    private static function answer(Crawler $page, string $address): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace($address, '', $page->filter('body')->text())));
    }
}
