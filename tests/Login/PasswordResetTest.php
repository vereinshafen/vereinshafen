<?php

namespace Vereinshafen\Core\Tests\Login;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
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
    /** More requests from one client than its limit allows. */
    private const int MANY_ADDRESSES = 25;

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

    #[Test]
    public function SEC_02_ResetsCountPerAccount(): void
    {
        self::saveMailSettings();
        $this->switchMemberLogin(true);
        $this->storeLoginMember('Svea', 'Ankerberg', self::EMAIL);
        // A second form of the address that the database finds as the same member.
        $variant = self::connection()->getDatabasePlatform() instanceof AbstractMySQLPlatform ? 'svéa@example.org' : 'Svea@Example.org';

        $this->requestReset(self::EMAIL);
        self::assertCount(1, self::mailIds(), 'The first request queued no mail.');
        $this->requestReset($variant);
        self::assertCount(1, self::mailIds(), 'A second request for the same member within 15 minutes queued a mail.');
    }

    #[Test]
    public function SEC_02_ResetsCountPerClientAddress(): void
    {
        self::saveMailSettings();
        $this->switchMemberLogin(true);
        $addresses = [];
        for ($number = 1; $number <= self::MANY_ADDRESSES; ++$number) {
            $address = sprintf('mitglied%d@example.org', $number);
            $this->storeLoginMember('Mitglied', 'Nummer ' . $number, $address);
            $addresses[] = $address;
        }

        $refusedAt = null;
        foreach ($addresses as $index => $address) {
            $before = count(self::mailIds());
            $this->requestReset($address);
            $queued = count(self::mailIds()) - $before;
            if ($refusedAt === null) {
                if ($queued === 0) {
                    $refusedAt = $index;
                }
                continue;
            }
            self::assertSame(0, $queued, sprintf('The request for %s after the limit of the client queued a mail.', $address));
        }
        self::assertNotNull($refusedAt, sprintf('%d requests from one client for different members all queued a mail.', self::MANY_ADDRESSES));
        self::assertGreaterThan(0, $refusedAt, 'The first request of the client was refused.');
    }
}
