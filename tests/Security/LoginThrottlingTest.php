<?php

namespace Vereinshafen\Core\Tests\Security;

use PHPUnit\Framework\Attributes\Test;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bridge\PhpUnit\ClockMock;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;

final class LoginThrottlingTest extends WebTestCase
{
    private const int MAX_ATTEMPTS = 5;
    // The throttling interval of the test environment (config/packages/security.yaml, when@test).
    private const int INTERVAL_SECONDS = 2;

    #[Test]
    public function AUTH_02_RepeatedWrongPasswordsAreSlowedDown(): void
    {
        // The throttling window runs on a mocked clock that stands still until the test moves it,
        // so the time the requests take does not matter.
        ClockMock::withClockMock(true);
        try {
            $this->runThrottling();
        } finally {
            ClockMock::withClockMock(false);
        }
    }

    private function runThrottling(): void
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
            LoginForm::submit($client, AdminFixture::USERNAME, 'ein-falsches-Passwort-' . $attempt);
            self::assertFalse(LoginForm::isLoggedIn($client), 'A wrong password logged in.');
        }

        $page = LoginForm::submit($client, AdminFixture::USERNAME, AdminFixture::PASSWORD);
        $alert = $page->filter('.alert-danger');
        self::assertGreaterThan(0, $alert->count(), 'The throttled login shows no error.');
        self::assertStringContainsString('Zu viele fehlgeschlagene Anmeldeversuche', $alert->text());
        self::assertFalse(LoginForm::isLoggedIn($client), 'The right password logged in although the login is throttled.');

        ClockMock::sleep(self::INTERVAL_SECONDS + 1);
        LoginForm::submit($client, AdminFixture::USERNAME, AdminFixture::PASSWORD);
        self::assertTrue(LoginForm::isLoggedIn($client), 'The right password still does not log in after the throttling interval.');
    }
}
