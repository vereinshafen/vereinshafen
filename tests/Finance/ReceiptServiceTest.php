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

        $file = self::file('Nachtrag.pdf', self::receiptContent());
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

        $receipt = $bookings->attachReceipt($id, self::file('Rechnung März.pdf', self::receiptContent()));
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

    /** @return iterable<string, array{bool}> whether the path is that of a file */
    public static function receiptPaths(): iterable
    {
        yield 'the path of a PDF' => [true];
        yield 'a path that is no file' => [false];
    }

    #[Test]
    #[DataProvider('receiptPaths')]
    public function FIN_08_ReceiptFromPathKeepsTheSource(bool $isFile): void
    {
        self::actAs();
        $id = (int) self::storeBooking(self::storeAccount(), -5000)->getId();
        $bookings = self::service(BookingService::class);

        if (!$isFile) {
            $shown = self::formErrors(ReceiptType::class, null, [], ['file' => self::upload('Beleg.html', "<!DOCTYPE html>\n<html><body><p>Beleg</p></body></html>\n")], 'file');
            $missing = self::dataDir() . '/source-missing/Rechnung.pdf';
            self::assertRefusedLikeForm('file', $shown, static fn(): mixed => $bookings->attachReceipt($id, $missing));
            self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__receipt'), 'A receipt of a path that is no file was kept.');
            self::assertStorageHolds();

            return;
        }

        $content = self::receiptContent();
        $source = self::file('Rechnung März.pdf', $content);
        $bookings->attachReceipt($id, $source);

        self::assertSame(1, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__receipt'), 'The file was not kept as a receipt.');
        self::assertStorageHolds('Rechnung März.pdf');
        $stored = glob(self::dataDir() . '/files/*/*') ?: [];
        self::assertCount(1, $stored);
        self::assertSame($content, file_get_contents($stored[0]), 'The stored receipt does not have the content of the file.');
        self::assertFileExists($source, 'The source file was not left in place.');
        self::assertSame($content, file_get_contents($source), 'The source file was changed.');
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
            $bookings->attachReceipt($id, self::file($name, self::receiptContent()));
            self::assertSame(1, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__receipt'), 'The PDF was not kept as a receipt.');
            self::assertStorageHolds($name);

            return;
        }

        $shown = self::formErrors(ReceiptType::class, null, [], ['file' => self::upload($name, $content)], 'file');
        self::assertRefusedLikeForm('file', $shown, static fn(): mixed => $bookings->attachReceipt($id, self::file($name, $content)));
        self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__receipt'), 'A receipt of the refused file was left.');
        self::assertStorageHolds();
    }
}
