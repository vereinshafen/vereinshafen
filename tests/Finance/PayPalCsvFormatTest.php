<?php

namespace Vereinshafen\Core\Tests\Finance;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Import\ParsedStatement;
use Vereinshafen\Finance\Import\PayPalCsvFormat;
use Vereinshafen\Finance\Import\UnreadableEntry;
use Vereinshafen\Finance\Import\UnreadableFileException;
use Vereinshafen\Finance\Intake\IncomingBooking;
use Vereinshafen\Finance\Intake\IncomingPart;

final class PayPalCsvFormatTest extends FinanceTestCase
{
    #[Test]
    #[DataProvider('languages')]
    public function IMP_02_ReadsGermanAndEnglish(string $file): void
    {
        $statement = self::parse($file);

        self::assertSame([
            ['1AB23456CD7890123', '2026-01-03', 4890, 'Erika Beispiel', 'erika@example.org', 'Spende, "Jugend"'],
            ['2BC34567DE8901234', '2026-01-04', 122221, 'Max Muster', 'max@example.org', 'Beitrag 2026'],
            // Without a name the other address names the other side.
            ['3CD45678EF9012345', '2026-01-05', -100000, 'bank@example.org', 'bank@example.org', 'Auszahlung'],
        ], array_map(self::described(...), $statement->bookings));
        self::assertNotNull($statement->closing);
        self::assertSame(27111, $statement->closing->cents);
        self::assertSame('2026-01-05', $statement->closing->on->format('Y-m-d'));
    }

    /** @return iterable<string, array{string}> */
    public static function languages(): iterable
    {
        yield 'German' => ['paypal-de.csv'];
        yield 'English' => ['paypal-en.csv'];
    }

    #[Test]
    public function IMP_02_FeeIsOwnPart(): void
    {
        [$donation, $payment, $withdrawal] = self::parse('paypal-de.csv')->bookings;

        self::assertSame(4890, $donation->amountCents);
        self::assertEqualsCanonicalizing([[5000, null], [-110, 'fee']], self::parts($donation));
        self::assertSame(122221, $payment->amountCents);
        self::assertEqualsCanonicalizing([[123456, null], [-1235, 'fee']], self::parts($payment));

        self::assertSame(-100000, $withdrawal->amountCents);
        self::assertNotContains('fee', array_column(self::parts($withdrawal), 1));
    }

    #[Test]
    public function IMP_04_UnreadableRows(): void
    {
        $statement = self::parse('paypal-unreadable.csv');

        self::assertSame(['5EF67890GH1234567', '9IJ01234KL5678901'], array_map(static fn(IncomingBooking $booking): string => $booking->externalId, $statement->bookings));
        self::assertSame([
            [3, 'import.unreadable.currency', ['%currency%' => 'USD']],
            [4, 'import.unreadable.memo', []],
            [5, 'import.unreadable.balance_impact', ['%value%' => 'Hold']],
            [6, 'import.unreadable.short_row', []],
        ], array_map(static fn(UnreadableEntry $entry): array => [$entry->position, $entry->reason, $entry->parameters], $statement->unreadable));

        // A missing required column names it; files not readable as CSV are refused as a whole.
        $files = [
            'paypal-missing-fee.csv' => 'import.unreadable.missing_column',
            'empty.csv' => null,
            'dup-header.csv' => null,
            'latin1.csv' => null,
            'semicolon.csv' => null,
            'unclosed-quote.csv' => null,
        ];
        foreach ($files as $file => $reason) {
            try {
                self::service(PayPalCsvFormat::class)->parse(self::importFixture($file));
                self::fail($file . ' must raise the unreadable-file error.');
            } catch (UnreadableFileException $exception) {
                self::assertStringStartsWith('import.unreadable.', $exception->reason, $file);
                self::assertSame($reason ?? $exception->reason, $exception->reason, $file);
            }
        }
    }

    private static function parse(string $file): ParsedStatement
    {
        $statement = self::service(PayPalCsvFormat::class)->parse(self::importFixture($file));
        self::assertNull($statement->accountIdentifier);

        return $statement;
    }

    /** @return array{string, string, int, string, string, string} */
    private static function described(IncomingBooking $booking): array
    {
        return [$booking->externalId, $booking->bookedOn->format('Y-m-d'), $booking->amountCents, $booking->counterparty, $booking->counterpartyAccount, $booking->purpose];
    }

    /** @return list<array{int, ?string}> */
    private static function parts(IncomingBooking $booking): array
    {
        return array_map(static fn(IncomingPart $part): array => [$part->amountCents, $part->categoryHint], $booking->parts);
    }
}
