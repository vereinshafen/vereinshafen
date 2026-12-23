<?php

namespace Vereinshafen\Core\Tests\Security;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use OverflowException;
use PHPUnit\Framework\Attributes\Test;
use Psr\Cache\CacheItemPoolInterface;
use ReflectionProperty;
use Symfony\Bridge\PhpUnit\ClockMock;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Lock\LockInterface;
use Symfony\Component\RateLimiter\LimiterInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Throwable;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\LoginForm;

final class LoginThrottlingTest extends WebTestCase
{
    private const int MAX_ATTEMPTS = 5;
    // The throttling interval of the test environment (config/packages/security.yaml, when@test).
    private const int INTERVAL_SECONDS = 2;

    /** The limiters of the login and of the reset mails, by service id. */
    private const array LIMITERS = ['limiter._login_local_main', 'limiter._login_global_main', 'limiter.login_reset'];

    /** How long a consumption waits for a held lock before the test counts it as waiting. */
    private const int WAIT_SECONDS = 1;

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

    /** The locks live in the database: they must be visible to every holder, outside of the rollback of a test. */
    #[Test]
    #[SkipDatabaseRollback]
    public function SEC_02_LimitersTakeALock(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        foreach (self::LIMITERS as $id) {
            $factory = $container->get($id);
            self::assertInstanceOf(RateLimiterFactoryInterface::class, $factory, $id);
            $key = 'sec-02-' . bin2hex(random_bytes(6));
            $holder = $factory->create($key);
            $other = $factory->create($key);

            $held = self::lockOf($holder);
            self::assertNotNull($held, sprintf('The limiter %s takes no lock.', $id));
            self::assertTrue($held->acquire(), sprintf('The lock of the limiter %s cannot be taken.', $id));
            try {
                self::assertTrue(self::waitsWhile(static fn() => $other->consume()), sprintf('The limiter %s consumed while another holder held the lock.', $id));
            } finally {
                $held->release();
            }

            $first = $factory->create($key)->consume();
            self::assertTrue($first->isAccepted(), sprintf('The limiter %s refuses after a consumption that waited.', $id));
            self::assertSame($first->getLimit() - 1, $first->getRemainingTokens(), sprintf('The waiting consumption of the limiter %s counted.', $id));
        }
    }

    /** The lock a limiter takes, null when it takes none. */
    private static function lockOf(LimiterInterface $limiter): ?LockInterface
    {
        $property = new ReflectionProperty($limiter, 'lock');
        $lock = $property->getValue($limiter);
        self::assertTrue($lock === null || $lock instanceof LockInterface);

        return $lock;
    }

    /** Runs $work with a deadline of WAIT_SECONDS; true when it was still waiting at the deadline. */
    private static function waitsWhile(callable $work): bool
    {
        $async = pcntl_async_signals(true);
        pcntl_signal(SIGALRM, static function (): never {
            throw new OverflowException('deadline');
        });
        pcntl_alarm(self::WAIT_SECONDS);
        try {
            $work();

            return false;
        } catch (Throwable $thrown) {
            // The lock wraps what interrupts its waiting.
            for ($cause = $thrown; $cause !== null; $cause = $cause->getPrevious()) {
                if ($cause instanceof OverflowException && $cause->getMessage() === 'deadline') {
                    return true;
                }
            }
            throw $thrown;
        } finally {
            pcntl_alarm(0);
            pcntl_signal(SIGALRM, SIG_DFL);
            pcntl_async_signals($async);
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
            LoginForm::submit($client, AdminFixture::EMAIL, 'ein-falsches-Passwort-' . $attempt);
            self::assertFalse(LoginForm::isLoggedIn($client), 'A wrong password logged in.');
        }

        $page = LoginForm::submit($client, AdminFixture::EMAIL, AdminFixture::PASSWORD);
        $alert = $page->filter('.alert-danger');
        self::assertGreaterThan(0, $alert->count(), 'The throttled login shows no error.');
        self::assertStringContainsString('Zu viele fehlgeschlagene Anmeldeversuche', $alert->text());
        self::assertFalse(LoginForm::isLoggedIn($client), 'The right password logged in although the login is throttled.');

        ClockMock::sleep(self::INTERVAL_SECONDS + 1);
        LoginForm::submit($client, AdminFixture::EMAIL, AdminFixture::PASSWORD);
        self::assertTrue(LoginForm::isLoggedIn($client), 'The right password still does not log in after the throttling interval.');
    }
}
