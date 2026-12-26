<?php

namespace Vereinshafen\Core\Tests\Finance;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Booking\BookingInput;
use Vereinshafen\Finance\Booking\BookingRefusal;
use Vereinshafen\Finance\Booking\BookingService;
use Vereinshafen\Finance\Booking\PartInput;
use Vereinshafen\Finance\FinanceModule;
use Vereinshafen\Finance\Year\ClosedYear;
use Vereinshafen\Finance\Year\YearClosing;
use Vereinshafen\Finance\Year\YearRefusal;
use Vereinshafen\Finance\Year\YearRefusedException;

final class YearClosingTest extends FinanceTestCase
{
    private const string CLOSED_DAY = '2025-03-01';

    /** @return iterable<string, array{string}> */
    public static function writes(): iterable
    {
        yield 'create' => ['create'];
        yield 'change' => ['change'];
        yield 'move in' => ['move in'];
        yield 'move out' => ['move out'];
        yield 'split' => ['split'];
        yield 'area transfer' => ['area transfer'];
        yield 'mark' => ['mark'];
        yield 'pair, from the closed year' => ['pair from closed'];
        yield 'pair, from the open year' => ['pair from open'];
        yield 'unmark' => ['unmark'];
        yield 'pair anew, the former partner in the closed year' => ['pair anew'];
    }

    #[Test]
    #[DataProvider('writes')]
    public function FIN_12_BookingsAreReadOnly(string $write): void
    {
        self::actAs();
        $account = self::storeAccount();
        $other = self::storeAccount('Sparkonto');
        $closedDay = new DateTimeImmutable(self::CLOSED_DAY);
        $closed = (int) self::storeBooking($account, -5000, self::CLOSED_DAY)->getId();
        $open = (int) self::storeBooking($other, 5000, self::openDay()->format('Y-m-d'))->getId();
        $next = (int) self::storeBooking($account, -5000, self::openDay()->format('Y-m-d'))->getId();
        $area = (int) self::area()->getId();
        $market = (int) self::area('Wintermarkt')->getId();
        $bookings = self::service(BookingService::class);
        if ($write === 'unmark' || $write === 'pair anew') {
            $bookings->markTransfer($closed, $open);
        }
        self::closeYear();

        $before = self::rows();
        $refusal = self::refusalOf(static fn() => match ($write) {
            'create' => $bookings->create(self::bookingInput($account, $closedDay)),
            'change' => $bookings->update($closed, self::bookingInput($account, $closedDay, -6000)),
            'move in' => $bookings->update($open, self::bookingInput($other, $closedDay, 5000)),
            'move out' => $bookings->update($closed, self::bookingInput($account, self::openDay())),
            'split' => $bookings->split($closed, [new PartInput($area, null, -3000), new PartInput($market, null, -2000)]),
            'area transfer' => $bookings->createAreaTransfer($closedDay, $area, $market, 5000, 'Anteil Gemeinkosten'),
            'mark' => $bookings->markTransfer($closed, null),
            'pair from closed' => $bookings->markTransfer($closed, $open),
            'pair from open' => $bookings->markTransfer($open, $closed),
            // Both bookings of the new pair lie in the open year.
            'pair anew' => $bookings->markTransfer($open, $next),
            // Called for the side in the open year; the other one lies in the closed year.
            default => $bookings->unmarkTransfer($open),
        });

        self::assertSame(BookingRefusal::YearClosed, $refusal);
        self::assertSame($before, self::rows());
    }

    #[Test]
    public function FIN_12_OtherYearsStayOpen(): void
    {
        self::actAs();
        $account = self::storeAccount();
        self::storeBooking($account, -5000, self::CLOSED_DAY);
        $open = (int) self::storeBooking($account, -100, self::openDay()->format('Y-m-d'))->getId();

        self::service(YearClosing::class)->close(2025);
        self::assertSame([2025], self::closedYears());

        $bookings = self::service(BookingService::class);
        $correction = (int) $bookings->create(self::bookingInput($account, self::openDay(), 5000))->getId();
        $bookings->update($open, self::bookingInput($account, self::openDay(), -200));
        self::assertSame(5000, self::stored(Booking::class, ['id' => $correction])->getAmountCents());
        self::assertSame(-200, self::stored(Booking::class, ['id' => $open])->getAmountCents());

        self::assertSame(YearRefusal::AlreadyClosed, self::closingRefusal(2025));
        self::assertSame(YearRefusal::NotOver, self::closingRefusal((int) self::openDay()->format('Y')));
        self::assertSame([2025], self::closedYears());
    }

    /** @return iterable<string, array{bool}> whether the booking is new */
    public static function writesWhileClosing(): iterable
    {
        yield 'new booking' => [true];
        yield 'change' => [false];
    }

    #[Test]
    #[DataProvider('writesWhileClosing')]
    public function FIN_12_NothingSlipsInWhileClosing(bool $new): void
    {
        self::actAs();
        $account = self::storeAccount();
        $id = (int) self::storeBooking($account, -5000, self::CLOSED_DAY)->getId();
        $input = self::bookingInput($account, new DateTimeImmutable(self::CLOSED_DAY), -6000);
        $bookings = self::service(BookingService::class);
        $before = self::rows();
        self::connection()->executeStatement(
            self::connection()->getDatabasePlatform() instanceof PostgreSQLPlatform
                ? "SET lock_timeout = '300ms'"
                : 'SET innodb_lock_wait_timeout = 1'
        );

        // Another kernel has a connection of its own; its transaction stays open, so the closing is not finished.
        $admin = self::stored(Admin::class, ['email' => AdminFixture::EMAIL]);
        $kernel = self::createKernel();
        $kernel->boot();
        $container = $kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);
        $tokens = $container->get('security.token_storage');
        self::assertInstanceOf(TokenStorageInterface::class, $tokens);
        $tokens->setToken(new UsernamePasswordToken($admin, AdminFixture::FIREWALL, $admin->getRoles()));
        $closing = $container->get(YearClosing::class);
        self::assertInstanceOf(YearClosing::class, $closing);
        $other = $container->get('database_connection');
        self::assertInstanceOf(Connection::class, $other);
        $other->beginTransaction();
        try {
            $closing->close(2025);
            $error = self::databaseError(static fn() => $new ? $bookings->create($input) : $bookings->update($id, $input));
            $other->commit();
        } finally {
            if ($other->isTransactionActive()) {
                $other->rollBack();
            }
            $other->close();
            $kernel->shutdown();
        }

        self::assertNotNull($error, 'The booking did not wait for the closing.');
        self::assertTrue($error->getSQLState() === '55P03' || $error->getCode() === 1205, 'Not the lock timeout: ' . $error->getMessage());
        self::assertSame([2025], self::closedYears());
        self::assertSame($before, self::rows());
    }

    /** @return iterable<string, array{non-empty-string|null, list<string>}> the key of the account (null: nobody) and its rights */
    public static function closers(): iterable
    {
        yield 'without finance.close' => ['kassenwart', [FinanceModule::CONFIGURE, FinanceModule::READ, FinanceModule::BOOK]];
        yield 'nobody' => [null, []];
        yield 'with finance.close' => ['vorstand', [FinanceModule::CLOSE]];
    }

    /**
     * @param non-empty-string|null $key
     * @param list<string>          $rights
     */
    #[Test]
    #[DataProvider('closers')]
    public function SEC_27_OwnRight(?string $key, array $rights): void
    {
        $container = self::getContainer();
        ActsAs::bySystem($container, static fn(): mixed => self::storeBooking(self::storeAccount(), -5000, self::CLOSED_DAY));
        $closing = self::service(YearClosing::class);
        if ($key === null) {
            ActsAs::nobody($container);
        } else {
            ActsAs::account($container, $key, $rights);
        }

        if ($key === null || !in_array(FinanceModule::CLOSE, $rights, true)) {
            $refused = false;
            try {
                $closing->close(2025);
            } catch (AccessDeniedException) {
                $refused = true;
            }
            self::assertTrue($refused, 'The year was closed without finance.close.');
            self::assertSame([], self::closedYears(), 'The refused closing closed the year.');
            self::assertFalse($closing->isClosed(new DateTimeImmutable(self::CLOSED_DAY)), 'The year is not open any more.');

            return;
        }

        $closing->close(2025);
        self::assertSame([2025], self::closedYears());
        self::assertSame($key, self::stored(ClosedYear::class, ['year' => 2025])->getClosedBy());
    }

    /** @param callable(): mixed $call */
    private static function databaseError(callable $call): ?DriverException
    {
        try {
            $call();
        } catch (DriverException $exception) {
            return $exception;
        }

        return null;
    }

    private static function closingRefusal(int $year): ?YearRefusal
    {
        try {
            self::service(YearClosing::class)->close($year);
        } catch (YearRefusedException $exception) {
            return $exception->reason;
        } finally {
            self::resetEntityManager();
        }

        return null;
    }

    private static function bookingInput(Account $account, DateTimeImmutable $day, int $cents = -5000): BookingInput
    {
        return new BookingInput((int) $account->getId(), $day, $cents, '', 'Testbuchung');
    }

    /** @return list<int> */
    private static function closedYears(): array
    {
        return array_map(intval(...), self::connection()->fetchFirstColumn('SELECT year FROM finance__closed_year ORDER BY year'));
    }

    /** @return list<list<array<string, mixed>>> all bookings and all parts as they are in the database */
    private static function rows(): array
    {
        return [
            self::connection()->fetchAllAssociative('SELECT * FROM finance__booking ORDER BY id'),
            self::connection()->fetchAllAssociative('SELECT * FROM finance__booking_part ORDER BY id'),
        ];
    }
}
