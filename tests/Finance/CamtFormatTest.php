<?php

namespace Vereinshafen\Core\Tests\Finance;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Import\CamtFormat;
use Vereinshafen\Finance\Import\ParsedStatement;
use Vereinshafen\Finance\Import\UnreadableEntry;
use Vereinshafen\Finance\Import\UnreadableFileException;
use Vereinshafen\Finance\Intake\IncomingBooking;

final class CamtFormatTest extends FinanceTestCase
{
    private const string OWN_IBAN = 'DE89370400440532013000';

    #[Test]
    #[DataProvider('reportAndStatement')]
    public function IMP_01_ReadsReportAndStatement(string $file): void
    {
        // The booking date is the calendar day of the file, whatever the time zone of PHP is.
        $timezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Berlin');
        try {
            $statement = self::parse($file);
        } finally {
            date_default_timezone_set($timezone);
        }

        self::assertSame(self::OWN_IBAN, $statement->accountIdentifier);
        self::assertSame([], $statement->unreadable);
        self::assertSame([
            ['2026-03-02', '2026-03-02', 4800, 'Erika Musterfrau', 'DE02120300000000202051', 'Mitgliedsbeitrag 2026 Mitglied 4711'],
            ['2026-03-02', '2026-03-02', -1250, 'Muster Hosting GmbH', 'DE02500105170137075030', 'Rechnung 2026-03 Webspace'],
            // Without a related party the bank's booking text names the other side.
            ['2026-03-02', '2026-03-02', -300, 'ENTGELTABSCHLUSS', '', 'Kontoführung 02.2026'],
        ], array_map(self::described(...), $statement->bookings));
    }

    /** @return iterable<string, array{string}> */
    public static function reportAndStatement(): iterable
    {
        yield 'camt.052 account report' => ['camt052-v08-synthetic.xml'];
        yield 'camt.053 statement' => ['camt053-v08-synthetic.xml'];
    }

    #[Test]
    public function IMP_01_ClosingBalance(): void
    {
        $closing = self::parse('camt052-v08-synthetic.xml')->closing;
        self::assertNotNull($closing);
        self::assertSame(103250, $closing->cents);
        self::assertSame('2026-03-02', $closing->on->format('Y-m-d'));

        self::assertNull(self::parse('camt052-v08-minimal.xml')->closing);
    }

    #[Test]
    #[DataProvider('externalIds')]
    public function IMP_03_ExternalId(int $entry, string $expected): void
    {
        $bookings = self::parse('camt052-v08-external-ids.xml')->bookings;

        self::assertCount(9, $bookings);
        self::assertSame($expected, $bookings[$entry - 1]->externalId);
    }

    /** @return iterable<string, array{int, string}> */
    public static function externalIds(): iterable
    {
        $anna = 'DE02120300000000202051';
        $bernd = 'DE02500105170137075030';
        $paid = self::hashed('2026-03-04', 3000, $bernd, 'BERND BEISPIEL', 'BEITRAG');

        yield 'with the reference of the bank' => [1, 'ref:REF-A'];
        yield 'without reference' => [2, self::hashed('2026-03-04', 2000, $anna, 'ANNA BEISPIEL', 'SPENDE MAI JUGEND')];
        yield 'empty reference' => [3, self::hashed('2026-03-04', 2100, $anna, 'ANNA BEISPIEL', 'SPENDE JUNI')];
        yield 'reference NONREF' => [4, self::hashed('2026-03-04', 2200, $anna, 'ANNA BEISPIEL', 'SPENDE JULI')];
        yield 'reference NOTPROVIDED' => [5, self::hashed('2026-03-04', 2300, $anna, 'ANNA BEISPIEL', 'SPENDE AUGUST')];
        yield 'first of three identical entries' => [6, $paid];
        yield 'second of three identical entries' => [7, $paid . '#2'];
        yield 'third of three identical entries' => [8, $paid . '#3'];
        yield 'debit without reference' => [9, self::hashed('2026-03-04', -500, $bernd, 'MUSTER HOSTING GMBH', 'RECHNUNG')];
    }

    #[Test]
    public function IMP_04_UnreadableEntries(): void
    {
        $statement = self::parse('camt052-v08-unreadable-entries.xml');

        self::assertSame(['ref:U1', 'ref:U5'], array_map(static fn(IncomingBooking $booking): string => $booking->externalId, $statement->bookings));
        self::assertSame([
            [2, 'import.unreadable.no_date', []],
            [3, 'import.unreadable.not_booked', []],
            [4, 'import.unreadable.currency', ['%currency%' => 'USD']],
        ], array_map(static fn(UnreadableEntry $entry): array => [$entry->position, $entry->reason, $entry->parameters], $statement->unreadable));

        try {
            self::parse('camt052-v08-broken.xml');
            self::fail('A broken camt file must raise the unreadable-file error.');
        } catch (UnreadableFileException $exception) {
            self::assertSame('import.unreadable.broken_file', $exception->reason);
        }
    }

    #[Test]
    public function SEC_02_DoctypeRefused(): void
    {
        // The internal entity blowup: a short entity, referenced often, that genkgo/camt would expand into the purpose.
        $references = str_repeat('&q;', 100);
        $content = self::importFixtureContent('camt052-v08-minimal.xml', [
            '<Document ' => '<!DOCTYPE Document [<!ENTITY q "' . str_repeat('x', 1000) . '">]>' . "\n" . '<Document ',
            '<BkTxCd/>' => '<BkTxCd/><AddtlNtryInf>' . $references . '</AddtlNtryInf>',
        ]);
        self::assertStringContainsString('<!DOCTYPE', $content);

        try {
            self::service(CamtFormat::class)->parse(self::importFile($content));
            self::fail('A camt file with a DOCTYPE is read.');
        } catch (UnreadableFileException $exception) {
            self::assertSame('import.unreadable.broken_file', $exception->reason);
        }
    }

    private static function parse(string $file): ParsedStatement
    {
        $format = self::service(CamtFormat::class);
        $path = self::importFixture($file);
        self::assertTrue($format->recognises($file, (string) file_get_contents($path, length: 4096)));

        return $format->parse($path);
    }

    /** @return array{string, ?string, int, string, string, string} */
    private static function described(IncomingBooking $booking): array
    {
        return [$booking->bookedOn->format('Y-m-d'), $booking->valueOn?->format('Y-m-d'), $booking->amountCents, $booking->counterparty, $booking->counterpartyAccount, $booking->purpose];
    }

    /** The external id of an entry without a usable reference, as ARCHITECTURE "File import" defines it. */
    private static function hashed(string $bookedOn, int $cents, string $account, string $name, string $purpose): string
    {
        return 'h:' . substr(hash('sha256', implode('|', [$bookedOn, (string) $cents, $account, $name, $purpose])), 0, 32);
    }
}
