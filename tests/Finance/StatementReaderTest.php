<?php

namespace Vereinshafen\Core\Tests\Finance;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Account\AccountKind;
use Vereinshafen\Finance\Import\ImportRefusal;
use Vereinshafen\Finance\Import\StatementReader;
use Vereinshafen\Finance\Import\UnreadableEntry;
use Vereinshafen\Finance\Intake\IncomingBooking;

final class StatementReaderTest extends FinanceTestCase
{
    private const string OWN_IBAN = 'DE89370400440532013000';
    private const string OTHER_IBAN = 'DE02120300000000202051';

    /** The fixture module adds a file format of its own (IMP-06). */
    protected static function modules(): array
    {
        return ['finance', 'import_format'];
    }

    #[Test]
    public function IMP_04_UnrecognisedFile(): void
    {
        $account = self::storeAccount();

        $refusal = self::importRefusalOf(static fn() => self::service(StatementReader::class)->read(self::importFile("Liebe Kassenwartin,\nanbei die Umsätze.\n"), 'notiz.txt', $account));

        self::assertSame(ImportRefusal::NotRecognised, $refusal);
    }

    /**
     * Each entry: name of the uploaded file (or of the ZIP entry), the fixture, and whether the IBAN of the account in it is replaced by another one.
     *
     * @return iterable<string, array{AccountKind, string|null, list<array{string, string, bool}>, ImportRefusal|null}>
     */
    public static function accounts(): iterable
    {
        yield 'camt file with another IBAN' => [AccountKind::Bank, self::OTHER_IBAN, [['umsaetze.xml', 'camt052-v08-synthetic.xml', false]], ImportRefusal::OtherAccount];
        yield 'ZIP with one file of another IBAN among others' => [AccountKind::Bank, self::OWN_IBAN, [
            ['umsaetze-1.xml', 'camt052-v08-synthetic.xml', false],
            ['umsaetze-2.xml', 'camt052-v08-minimal.xml', true],
            ['umsaetze-3.xml', 'camt053-v08-synthetic.xml', false],
        ], ImportRefusal::OtherAccount];
        yield 'PayPal file for a bank account' => [AccountKind::Bank, null, [['Download.CSV', 'paypal-de.csv', false]], ImportRefusal::WrongKind];
        yield 'same IBAN in another spelling' => [AccountKind::Bank, 'de89 3704 0044 0532 0130 00', [['umsaetze.xml', 'camt052-v08-synthetic.xml', false]], null];
        yield 'account without identifier' => [AccountKind::Bank, null, [['umsaetze.xml', 'camt052-v08-synthetic.xml', false]], null];
    }

    /** @param list<array{string, string, bool}> $files */
    #[Test]
    #[DataProvider('accounts')]
    public function IMP_05_OtherAccount(AccountKind $kind, ?string $identifier, array $files, ?ImportRefusal $expected): void
    {
        $account = self::storeAccount(kind: $kind, identifier: $identifier);
        $entries = [];
        foreach ($files as [$name, $fixture, $foreign]) {
            $entries[$name] = self::importFixtureContent($fixture, $foreign ? [self::OWN_IBAN => self::OTHER_IBAN] : []);
        }
        [$path, $fileName] = count($entries) === 1
            ? [self::importFile((string) reset($entries)), (string) array_key_first($entries)]
            : [self::zipOf($entries), 'umsaetze.zip'];

        $reading = null;
        $refusal = self::importRefusalOf(static function () use ($path, $fileName, $account, &$reading): void {
            $reading = self::service(StatementReader::class)->read($path, $fileName, $account);
        });

        self::assertSame($expected, $refusal);
        if ($expected === null) {
            self::assertNotNull($reading);
            self::assertCount(3, $reading->bookings);
        }
    }

    #[Test]
    public function IMP_06_ExtensionFormat(): void
    {
        $account = self::storeAccount(identifier: self::OWN_IBAN);
        $file = self::importFile("VEREINSHAFEN-LINES DE89370400440532013000\n2026-03-02;4800;Erika Musterfrau;Mitgliedsbeitrag 2026\n2026-03-03;-1250;Muster Hosting GmbH;Webspace\n");

        $reading = self::service(StatementReader::class)->read($file, 'umsaetze.lines', $account);

        self::assertSame('fixture_lines', $reading->source);
        self::assertSame(['format.lines', 'import_format'], [$reading->formatLabel, $reading->formatDomain]);
        self::assertSame([], $reading->unreadable);
        self::assertSame([
            ['lines:2', '2026-03-02', 4800, 'Erika Musterfrau', 'Mitgliedsbeitrag 2026'],
            ['lines:3', '2026-03-03', -1250, 'Muster Hosting GmbH', 'Webspace'],
        ], array_map(
            static fn(IncomingBooking $booking): array => [$booking->externalId, $booking->bookedOn->format('Y-m-d'), $booking->amountCents, $booking->counterparty, $booking->purpose],
            $reading->bookings
        ));
    }

    #[Test]
    public function IMP_12_ZipArchive(): void
    {
        $account = self::storeAccount(identifier: self::OWN_IBAN);
        // The later closing balance is in the first file and the one with the earlier name.
        $zip = self::zipOf([
            'umsaetze-1.xml' => self::importFixtureContent('camt052-v08-synthetic.xml', ['2026-03-02' => '2026-03-05', '1032.50' => '1100.00', 'SYNTHREF' => 'LATERREF']),
            'liesmich.txt' => "Umsätze März\n",
            'umsaetze-2.xml' => self::importFixtureContent('camt053-v08-synthetic.xml'),
        ]);

        $reading = self::service(StatementReader::class)->read($zip, 'umsaetze.zip', $account);

        self::assertSame('camt', $reading->source);
        self::assertSame(
            ['ref:LATERREF0000000000000001', 'ref:LATERREF0000000000000002', 'ref:LATERREF0000000000000003', 'ref:SYNTHREF0000000000000001', 'ref:SYNTHREF0000000000000002', 'ref:SYNTHREF0000000000000003'],
            array_map(static fn(IncomingBooking $booking): string => $booking->externalId, $reading->bookings)
        );
        self::assertNotNull($reading->closing);
        self::assertSame([110000, '2026-03-05'], [$reading->closing->cents, $reading->closing->on->format('Y-m-d')]);
        self::assertSame(
            [['liesmich.txt', 'import.unreadable.not_recognised']],
            array_map(static fn(UnreadableEntry $entry): array => [$entry->file, $entry->reason], $reading->unreadable)
        );

        $tooMany = [];
        for ($entry = 1; $entry <= 1001; ++$entry) {
            $tooMany[sprintf('leer-%04d.txt', $entry)] = '';
        }
        self::assertSame(ImportRefusal::ArchiveTooLarge, self::importRefusalOf(static fn() => self::service(StatementReader::class)->read(self::zipOf($tooMany), 'viele.zip', $account)), 'More than 1000 entries');

        $oversized = self::zipOf(['umsaetze.xml' => self::importFixtureContent('camt052-v08-synthetic.xml'), 'gross.txt' => str_repeat('0', 5 * 1024 * 1024 + 1)]);
        self::assertSame(ImportRefusal::ArchiveTooLarge, self::importRefusalOf(static fn() => self::service(StatementReader::class)->read($oversized, 'gross.zip', $account)), 'An entry over 5 MB');
    }
}
