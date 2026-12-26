<?php

namespace Vereinshafen\Core\Tests\Finance;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Account\AccountKind;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Booking\BookingPart;
use Vereinshafen\Finance\Category\Category;
use Vereinshafen\Finance\FinanceModule;
use Vereinshafen\Finance\Intake\BookingIntake;
use Vereinshafen\Finance\Intake\IncomingBooking;
use Vereinshafen\Finance\Intake\IncomingPart;
use Vereinshafen\Finance\Intake\IntakePreview;
use Vereinshafen\Finance\Intake\IntakeReason;
use Vereinshafen\Finance\Intake\InvalidBooking;

final class BookingIntakeTest extends FinanceTestCase
{
    #[Test]
    public function IMP_02_FeePartCategory(): void
    {
        self::actAs();
        $donation = static fn(string $id): IncomingBooking => self::incoming($id, 4890, parts: [new IncomingPart(5000), new IncomingPart(-110, 'fee')]);

        // Without the category "Gebühren" the fee part stays without category.
        $entityManager = self::service(EntityManagerInterface::class);
        $entityManager->remove(self::stored(Category::class, ['name' => 'Gebühren']));
        $entityManager->flush();
        $without = self::storeAccount('PayPal ohne Gebühren', kind: AccountKind::Paypal);
        self::commit($without, [$donation('1AB23456CD7890123')]);
        self::assertSame([['Verein', null, 5000], ['Verein', null, -110]], self::partsOf($without));

        self::storeCategory('Gebühren');
        $with = self::storeAccount('PayPal', kind: AccountKind::Paypal);
        self::commit($with, [$donation('1AB23456CD7890123')]);
        self::assertSame([['Verein', null, 5000], ['Verein', 'Gebühren', -110]], self::partsOf($with));
    }

    #[Test]
    public function IMP_03_KnownBookings(): void
    {
        self::actAs();
        $account = self::storeAccount();
        self::storeImportedBooking($account, 'ref:A');
        $input = [self::incoming('ref:A'), self::incoming('ref:B', 1000), self::incoming('ref:B', 1000), self::incoming('ref:C', -300)];

        $preview = self::service(BookingIntake::class)->preview((int) $account->getId(), $input);
        self::assertSame(['ref:B', 'ref:C'], self::ids($preview->new));
        self::assertSame(['ref:A', 'ref:B'], self::ids($preview->known), 'An id repeated within one input counts once.');

        self::commit($account, $input);
        self::assertSame(['ref:A', 'ref:B', 'ref:C'], self::storedIds($account));

        $again = self::service(BookingIntake::class)->preview((int) $account->getId(), $input);
        self::assertSame([], self::ids($again->new));
        self::commit($account, $input);
        self::assertSame(['ref:A', 'ref:B', 'ref:C'], self::storedIds($account), 'The same input a second time adds nothing.');

        $other = self::storeAccount('Sparkonto');
        $elsewhere = self::service(BookingIntake::class)->preview((int) $other->getId(), $input);
        self::assertSame(['ref:A', 'ref:B', 'ref:C'], self::ids($elsewhere->new), 'The same id on another account is new.');
    }

    #[Test]
    public function IMP_04_Preview(): void
    {
        self::actAs();
        $account = self::storeAccount();
        self::storeImportedBooking($account, 'ref:KNOWN', bookedOn: '2026-02-01');
        self::closeYear(2025);
        $bookingRows = self::bookingCount();

        $preview = self::service(BookingIntake::class)->preview((int) $account->getId(), [
            self::incoming('ref:NEW', bookedOn: '2026-03-02'),
            self::incoming('ref:KNOWN', bookedOn: '2026-02-01'),
            self::incoming('ref:EARLY', bookedOn: '2024-12-31'),
            self::incoming('ref:CLOSED', bookedOn: '2025-06-30'),
        ]);

        self::assertSame(['ref:NEW'], self::ids($preview->new));
        self::assertSame(['ref:KNOWN'], self::ids($preview->known));
        self::assertSame(
            [['ref:EARLY', IntakeReason::BeforeOpening], ['ref:CLOSED', IntakeReason::ClosedYear]],
            array_map(static fn(InvalidBooking $invalid): array => [$invalid->booking->externalId, $invalid->reason], $preview->invalid)
        );
        self::assertSame($bookingRows, self::bookingCount(), 'The preview stored a booking.');
        self::assertSame(1, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__intake'), 'The preview stored an intake.');
    }

    #[Test]
    public function SEC_28_CommitChecksAgain(): void
    {
        $container = self::getContainer();
        $account = ActsAs::bySystem($container, static function (): Account {
            $account = self::storeAccount();
            self::storeImportedBooking($account, 'ref:KNOWN');

            return $account;
        });
        $intakes = (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__intake');
        // Built by hand: every booking is listed as new, as no preview of the service would list them.
        $preview = new IntakePreview([
            self::incoming('ref:VALID'),
            self::incoming('ref:ZERO', 0),
            self::incoming('ref:EARLY', bookedOn: '2024-12-31'),
            self::incoming('ref:KNOWN'),
            self::incoming('ref:TWIN', 1000),
            self::incoming('ref:TWIN', 1000),
            self::incoming(str_repeat('x', 101)),
        ], [], []);
        ActsAs::account($container, 'kassenwart', [FinanceModule::READ, FinanceModule::BOOK]);

        self::service(BookingIntake::class)->commit((int) $account->getId(), 'test', 'umsaetze.csv', $preview, null);

        self::assertSame(['ref:KNOWN', 'ref:VALID', 'ref:TWIN'], self::storedIds($account));
        self::assertSame($intakes + 1, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__intake'), 'The commit wrote no intake.');
    }

    #[Test]
    public function SEC_28_ExternalIdLength(): void
    {
        $container = self::getContainer();
        $account = ActsAs::bySystem($container, static fn(): Account => self::storeAccount());
        ActsAs::account($container, 'kassenwart', [FinanceModule::READ, FinanceModule::BOOK]);
        $long = str_repeat('x', 101);

        $preview = self::service(BookingIntake::class)->preview((int) $account->getId(), [self::incoming($long)]);

        self::assertSame([], self::ids($preview->new));
        self::assertSame(
            [[$long, IntakeReason::ExternalIdTooLong]],
            array_map(static fn(InvalidBooking $invalid): array => [$invalid->booking->externalId, $invalid->reason], $preview->invalid)
        );
        self::assertSame(
            'Die Kennung der Buchung ist länger als 100 Zeichen. Dieser Eintrag wird nicht importiert.',
            self::service(TranslatorInterface::class)->trans('intake.invalid.' . IntakeReason::ExternalIdTooLong->value, [], 'finance', 'de')
        );
    }

    /** @param list<IncomingBooking> $bookings */
    private static function commit(Account $account, array $bookings): void
    {
        $intake = self::service(BookingIntake::class);
        $intake->commit((int) $account->getId(), 'test', 'umsaetze.csv', $intake->preview((int) $account->getId(), $bookings), null);
    }

    /**
     * @param list<IncomingBooking> $bookings
     *
     * @return list<string>
     */
    private static function ids(array $bookings): array
    {
        return array_map(static fn(IncomingBooking $booking): string => $booking->externalId, $bookings);
    }

    /** @return list<string> the external ids of the stored bookings of the account, in the order they were stored */
    private static function storedIds(Account $account): array
    {
        return array_map(strval(...), self::connection()->fetchFirstColumn('SELECT external_id FROM finance__booking WHERE account_id = ? ORDER BY id', [$account->getId()]));
    }

    private static function bookingCount(): int
    {
        return (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__booking');
    }

    /** @return list<array{string, string|null, int}> area, category and amount of each part of the only booking of the account */
    private static function partsOf(Account $account): array
    {
        return array_map(
            static fn(BookingPart $part): array => [$part->getArea()->getName(), $part->getCategory()?->getName(), $part->getAmountCents()],
            self::stored(Booking::class, ['account' => $account->getId()])->getParts()
        );
    }
}
