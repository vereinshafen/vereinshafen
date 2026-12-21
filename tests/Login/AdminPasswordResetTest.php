<?php

namespace Vereinshafen\Core\Tests\Login;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;
use Vereinshafen\Core\Tests\Support\LoginTestCase;

final class AdminPasswordResetTest extends LoginTestCase
{
    use ClockSensitiveTrait;

    private const string NEW_PASSWORD = 'ein-neues-langes-Passwort';
    private const string LINK_PREFIX = '/login/reset/';
    private const int HOUR = 3600;

    #[Test]
    public function AUTH_05_LinkSetsAdministratorPassword(): void
    {
        self::saveMailSettings();
        self::mockTime();
        // Member login stays off, as LoginTestCase leaves it.

        $this->requestReset(strtoupper(AdminFixture::EMAIL));
        $link = self::mailedLink(AdminFixture::EMAIL, self::LINK_PREFIX);
        $this->setPasswordWith($link, self::NEW_PASSWORD);

        $this->logIn(AdminFixture::USERNAME, self::NEW_PASSWORD);
        self::assertTrue(LoginForm::isLoggedIn($this->client), 'The new password does not log the administrator in.');
        $this->logIn(AdminFixture::USERNAME, AdminFixture::PASSWORD);
        self::assertFalse(LoginForm::isLoggedIn($this->client), 'The old password still logs the administrator in.');

        $this->client->restart();
        self::assertSame(0, self::passwordFields($this->client->request('GET', $link))->count(), 'The link works a second time.');

        // A second link; the requests for one address are limited, so the limit of the first one is lifted.
        self::clearRateLimits();
        $this->requestReset(AdminFixture::EMAIL);
        $second = self::mailedLink(AdminFixture::EMAIL, self::LINK_PREFIX);
        self::assertNotSame($link, $second, 'No new link was mailed.');
        self::advance(self::HOUR - 60);
        $this->client->restart();
        self::assertSame(2, self::passwordFields($this->client->request('GET', $second))->count(), 'The link is refused within one hour.');
        self::advance(120);
        $this->client->restart();
        self::assertSame(0, self::passwordFields($this->client->request('GET', $second))->count(), 'The link still works after one hour.');
    }

    /** @return iterable<string, array{bool}> */
    public static function memberLogin(): iterable
    {
        yield 'member login on' => [true];
        yield 'member login off' => [false];
    }

    #[Test]
    #[DataProvider('memberLogin')]
    public function AUTH_05_DoesNotRevealAddress(bool $memberLogin): void
    {
        self::saveMailSettings();
        $this->switchMemberLogin($memberLogin);
        $unknown = 'niemand@example.org';

        $expected = self::answer($this->requestReset($unknown), $unknown);
        $status = $this->client->getResponse()->getStatusCode();
        $mails = self::mailIds();

        self::clearRateLimits();
        $answer = self::answer($this->requestReset(AdminFixture::EMAIL), AdminFixture::EMAIL);
        self::assertSame($status, $this->client->getResponse()->getStatusCode());
        self::assertSame($expected, $answer, 'The page answers the administrator\'s address differently.');
        self::assertCount(count($mails) + 1, self::mailIds(), 'The administrator got no mail, so the answers were not compared for a known address.');
    }

    /** Lifts the limit of the requests for a new password, as if its interval had passed. */
    private static function clearRateLimits(): void
    {
        $limits = self::getContainer()->get('cache.rate_limiter');
        self::assertInstanceOf(CacheItemPoolInterface::class, $limits);
        $limits->clear();
    }
}
