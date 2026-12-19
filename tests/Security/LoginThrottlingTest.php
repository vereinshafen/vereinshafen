<?php

namespace Vereinshafen\Core\Tests\Security;

use PHPUnit\Framework\Attributes\Test;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;

final class LoginThrottlingTest extends WebTestCase
{
    private const int MAX_ATTEMPTS = 5;
    private const float RELEASE_DEADLINE_SECONDS = 10.0;
    private const int POLL_MICROSECONDS = 200_000;

    #[Test]
    public function AUTH_02_RepeatedWrongPasswordsAreSlowedDown(): void
    {
        $client = self::createClient();
        AdminFixture::create($client);

        // Counts left over from earlier tests would shift the window.
        $container = $client->getContainer();
        if ($container->has('cache.rate_limiter')) {
            /** @var CacheItemPoolInterface $limits */
            $limits = $container->get('cache.rate_limiter');
            $limits->clear();
        }

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; ++$attempt) {
            LoginForm::submit($client, AdminFixture::USERNAME, 'ein-falsches-Passwort-'.$attempt);
            self::assertFalse(LoginForm::isLoggedIn($client), 'A wrong password logged in.');
        }

        $page = LoginForm::submit($client, AdminFixture::USERNAME, AdminFixture::PASSWORD);
        $alert = $page->filter('.alert-danger');
        self::assertGreaterThan(0, $alert->count(), 'The throttled login shows no error.');
        self::assertStringContainsString('Zu viele fehlgeschlagene Anmeldeversuche', $alert->text());
        self::assertFalse(LoginForm::isLoggedIn($client), 'The right password logged in although the login is throttled.');

        $deadline = microtime(true) + self::RELEASE_DEADLINE_SECONDS;
        do {
            usleep(self::POLL_MICROSECONDS);
            LoginForm::submit($client, AdminFixture::USERNAME, AdminFixture::PASSWORD);
            $loggedIn = LoginForm::isLoggedIn($client);
        } while (!$loggedIn && microtime(true) < $deadline);

        self::assertTrue($loggedIn, 'The right password still does not log in after the throttling interval.');
    }
}
