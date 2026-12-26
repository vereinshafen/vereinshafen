<?php

namespace Vereinshafen\Core\Tests\Finance;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Booking\BookingKind;
use Vereinshafen\Finance\Booking\BookingRefusal;
use Vereinshafen\Finance\Booking\BookingService;
use Vereinshafen\Finance\FinanceModule;
use Vereinshafen\Finance\Log\LogAction;
use Vereinshafen\Finance\Log\LogEntry;
use Vereinshafen\Finance\Receipt\Receipt;
use Vereinshafen\Finance\Receipt\ReceiptType;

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

    #[Test]
    public function FIN_18_MarkIsLoggedAndRefused(): void
    {
        self::actAs();
        $giro = self::storeAccount();
        $today = self::openDay()->format('Y-m-d');
        $marked = (int) self::storeBooking($giro, -5000, $today)->getId();
        $closed = (int) self::storeBooking($giro, -900, '2025-03-01')->getId();
        $transfer = (int) self::storeBooking($giro, 30000, $today, kind: BookingKind::Transfer)->getId();
        self::closeYear();
        $bookings = self::service(BookingService::class);

        $bookings->markNoReceipt($marked, true);
        $entries = self::logEntries();
        self::assertCount(1, $entries);
        self::assertSame($marked, $entries[0]->getBooking()->getId());
        self::assertSame(LogAction::Updated, $entries[0]->getAction());
        self::assertFalse($entries[0]->getBefore()['no_receipt'] ?? null);
        self::assertTrue($entries[0]->getAfter()['no_receipt'] ?? null);

        self::assertSame(BookingRefusal::YearClosed, self::refusalOf(static fn() => self::service(BookingService::class)->markNoReceipt($closed, true)));
        self::resetEntityManager();
        self::assertSame(BookingRefusal::NotRegular, self::refusalOf(static fn() => self::service(BookingService::class)->markNoReceipt($transfer, true)));
        self::resetEntityManager();

        self::assertCount(1, self::logEntries(), 'A refused mark was logged.');
        foreach ([$closed, $transfer] as $id) {
            self::assertFalse(self::stored(Booking::class, ['id' => $id])->isNoReceipt(), 'A refused mark was saved.');
        }
    }

    /** @return iterable<string, array{string, string|null}> the name and the content of the file, null: a PDF, which is served */
    public static function receiptFiles(): iterable
    {
        yield 'a text file named Beleg.pdf' => ['Beleg.pdf', "Kassenbeleg vom 1. März 2025\nBetrag: 50,00 EUR\n"];
        yield 'an HTML file' => ['Beleg.html', "<!DOCTYPE html>\n<html><head><title>Beleg</title></head><body><p>Kassenbeleg</p></body></html>\n"];
        yield 'a PDF' => ['Beleg.pdf', null];
    }

    #[Test]
    #[DataProvider('receiptFiles')]
    public function SEC_28_ReceiptType(string $name, ?string $content): void
    {
        $container = self::getContainer();
        $id = ActsAs::bySystem($container, static fn(): int => (int) self::storeBooking(self::storeAccount(), -5000)->getId());
        ActsAs::account($container, 'kassenwart', [FinanceModule::READ, FinanceModule::BOOK]);
        $bookings = self::service(BookingService::class);

        if ($content === null) {
            $bookings->attachReceipt($id, self::upload($name, self::receiptContent()));
            self::assertSame(1, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__receipt'), 'The PDF was not kept as a receipt.');
            self::assertStorageHolds($name);

            return;
        }

        $shown = self::formErrors(ReceiptType::class, null, [], ['file' => self::upload($name, $content)], 'file');
        self::assertRefusedLikeForm('file', $shown, static fn(): mixed => $bookings->attachReceipt($id, self::upload($name, $content)));
        self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__receipt'), 'A receipt of the refused file was left.');
        self::assertStorageHolds();
    }
}
