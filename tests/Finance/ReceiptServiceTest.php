<?php

namespace Vereinshafen\Core\Tests\Finance;

use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Booking\BookingRefusal;
use Vereinshafen\Finance\Booking\BookingService;
use Vereinshafen\Finance\Log\LogEntry;
use Vereinshafen\Finance\Receipt\Receipt;

final class ReceiptServiceTest extends FinanceTestCase
{
    #[Test]
    public function FIN_12_ReceiptsAreReadOnly(): void
    {
        self::actAs();
        $booking = self::storeBooking(self::storeAccount(), -5000);
        $id = (int) $booking->getId();
        $receipt = (int) self::storeReceipt($booking)->getId();
        self::closeYear();

        $file = self::upload('Nachtrag.pdf', self::receiptContent());
        self::assertSame(BookingRefusal::YearClosed, self::refusalOf(static fn() => self::service(BookingService::class)->attachReceipt($id, $file)));
        self::resetEntityManager();
        self::assertSame(BookingRefusal::YearClosed, self::refusalOf(static fn() => self::service(BookingService::class)->removeReceipt($id, $receipt)));

        self::assertSame($receipt, self::stored(Receipt::class, [])->getId());
        self::assertStorageHolds('Quittung.pdf');
    }

    #[Test]
    public function FIN_13_ReceiptsAreLogged(): void
    {
        self::actAs();
        $id = (int) self::storeBooking(self::storeAccount(), -5000)->getId();
        $bookings = self::service(BookingService::class);

        $receipt = $bookings->attachReceipt($id, self::upload('Rechnung März.pdf', self::receiptContent()));
        $bookings->removeReceipt($id, (int) $receipt->getId());

        self::assertSame(
            [[$id, null, ['receipt' => 'Rechnung März.pdf']], [$id, ['receipt' => 'Rechnung März.pdf'], null]],
            array_map(static fn(LogEntry $entry): array => [$entry->getBooking()->getId(), $entry->getBefore(), $entry->getAfter()], self::logEntries())
        );
    }
}
