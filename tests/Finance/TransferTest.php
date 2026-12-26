<?php

namespace Vereinshafen\Core\Tests\Finance;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Account\BalanceService;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Booking\BookingInput;
use Vereinshafen\Finance\Booking\BookingKind;
use Vereinshafen\Finance\Booking\BookingRefusal;
use Vereinshafen\Finance\Booking\BookingService;
use Vereinshafen\Finance\Category\Category;

final class TransferTest extends FinanceTestCase
{
    #[Test]
    public function FIN_06_PairsBothSides(): void
    {
        self::actAs();
        $bank = self::storeAccount(openingCents: 100000);
        $savings = self::storeAccount('Sparkonto', openingCents: 5000);
        $category = self::stored(Category::class, ['name' => 'Sonstige Ausgaben']);
        $out = (int) self::storeBooking($bank, -30000, parts: [[self::area(), $category, -20000], [self::area('Sommerfest'), $category, -10000]])->getId();
        $in = (int) self::storeBooking($savings, 30000, parts: [[self::area(), $category, 30000]])->getId();

        self::service(BookingService::class)->markTransfer($out, $in);

        self::assertSame(['Girokonto', 'transfer', $in, [[null, -20000], [null, -10000]]], self::state($out));
        self::assertSame(['Sparkonto', 'transfer', $out, [[null, 30000]]], self::state($in));
        $balances = self::service(BalanceService::class);
        self::assertSame(70000, $balances->balance((int) $bank->getId(), BalanceService::today()));
        self::assertSame(35000, $balances->balance((int) $savings->getId(), BalanceService::today()));
    }

    #[Test]
    public function FIN_06_PairsAnew(): void
    {
        self::actAs();
        $out = self::booking('Girokonto', -5000);
        // The former partner has the higher id: pairing anew in one step then hits the unique key (E81).
        $next = self::booking('Sparkonto', 5000);
        $former = self::booking('Barkasse', 5000);
        $bookings = self::service(BookingService::class);

        $bookings->markTransfer($out, null);
        self::assertSame(['Girokonto', 'transfer', null, [[null, -5000]]], self::state($out));

        $bookings->markTransfer($out, $former);
        self::assertSame(['Girokonto', 'transfer', $former, [[null, -5000]]], self::state($out));
        self::assertSame(['Barkasse', 'transfer', $out, [[null, 5000]]], self::state($former));

        $bookings->markTransfer($out, $next);
        self::assertSame(['Girokonto', 'transfer', $next, [[null, -5000]]], self::state($out));
        self::assertSame(['Sparkonto', 'transfer', $out, [[null, 5000]]], self::state($next));
        self::assertSame(['Barkasse', 'transfer', null, [[null, 5000]]], self::state($former));
    }

    /** @return iterable<string, array{string, string}> the partner, the reason */
    public static function wrongPartners(): iterable
    {
        yield 'same account' => ['same account', 'partner_mismatch'];
        yield 'another amount' => ['another amount', 'partner_mismatch'];
        yield 'paired elsewhere' => ['paired elsewhere', 'changed_meanwhile'];
        yield 'area transfer' => ['area transfer', 'partner_mismatch'];
    }

    #[Test]
    #[DataProvider('wrongPartners')]
    public function FIN_06_WrongPartnerIsRefused(string $case, string $reason): void
    {
        self::actAs();
        $out = self::booking('Girokonto', -5000);
        $third = self::booking('Barkasse', -5000);
        $partner = match ($case) {
            'same account' => (int) self::storeBooking(self::stored(Booking::class, ['id' => $out])->getAccount(), 5000)->getId(),
            'another amount' => self::booking('Sparkonto', 4999),
            'paired elsewhere' => self::booking('Sparkonto', 5000),
            default => (int) self::storeBooking(null, 0, parts: [[self::area(), null, -5000], [self::area('Sommerfest'), null, 5000]], kind: BookingKind::AreaTransfer)->getId(),
        };
        if ($case === 'paired elsewhere') {
            self::service(BookingService::class)->markTransfer($third, $partner);
        }

        $before = array_map(self::state(...), [$out, $third, $partner]);
        $refusal = self::refusalOf(static fn() => self::service(BookingService::class)->markTransfer($out, $partner));
        self::assertSame(BookingRefusal::from($reason), $refusal);
        self::assertSame($before, array_map(self::state(...), [$out, $third, $partner]));
    }

    /** @return iterable<string, array{bool, int}> whether the account changes, the new amount */
    public static function fixedValues(): iterable
    {
        yield 'account' => [true, -5000];
        yield 'amount' => [false, -6000];
    }

    #[Test]
    #[DataProvider('fixedValues')]
    public function FIN_06_UndoesThePairing(bool $otherAccount, int $cents): void
    {
        self::actAs();
        $out = self::booking('Girokonto', -5000);
        $in = self::booking('Sparkonto', 5000);
        $other = self::storeAccount('Barkasse');
        $bookings = self::service(BookingService::class);

        $bookings->markTransfer($out, $in);
        $bookings->unmarkTransfer($out);
        self::assertSame(['Girokonto', 'regular', null, [[null, -5000]]], self::state($out));
        self::assertSame(['Sparkonto', 'regular', null, [[null, 5000]]], self::state($in));

        // The refused call comes last: it may leave the entity manager closed.
        $bookings->markTransfer($out, $in);
        $accountId = (int) ($otherAccount ? $other : self::stored(Booking::class, ['id' => $out])->getAccount())?->getId();
        $input = new BookingInput($accountId, new DateTimeImmutable('2025-02-01'), $cents, '', 'Testbuchung');
        self::assertSame(BookingRefusal::PairedFixed, self::refusalOf(static fn() => $bookings->update($out, $input)));
        self::assertSame(['Girokonto', 'transfer', $in, [[null, -5000]]], self::state($out));
        self::assertSame(['Sparkonto', 'transfer', $out, [[null, 5000]]], self::state($in));
    }

    /** The id of a regular booking with a category, the only one of a new account with this name. */
    private static function booking(string $account, int $cents): int
    {
        $category = self::stored(Category::class, ['name' => 'Sonstige Ausgaben']);

        return (int) self::storeBooking(self::storeAccount($account), $cents, parts: [[self::area(), $category, $cents]])->getId();
    }

    /** @return array{string|null, string, int|null, list<array{string|null, int}>} account, kind, id of the partner, category and amount of each part */
    private static function state(int $bookingId): array
    {
        $booking = self::stored(Booking::class, ['id' => $bookingId]);
        $parts = [];
        $sum = 0;
        foreach ($booking->getParts() as $part) {
            $parts[] = [$part->getCategory()?->getName(), $part->getAmountCents()];
            $sum += $part->getAmountCents();
        }
        self::assertSame($booking->getAmountCents(), $sum, 'The parts do not add up to the amount.');

        return [$booking->getAccount()?->getName(), $booking->getKind()->value, $booking->getPartner()?->getId(), $parts];
    }
}
