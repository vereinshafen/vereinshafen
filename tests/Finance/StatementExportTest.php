<?php

namespace Vereinshafen\Core\Tests\Finance;

use DateTimeInterface;
use OpenSpout\Common\Entity\Row;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Money\Euro;
use Vereinshafen\Core\Settings\Settings;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Core\Tests\Support\PdfText;
use Vereinshafen\Core\Tests\Support\SpreadsheetFile;
use Vereinshafen\Finance\Account\AccountKinds;
use Vereinshafen\Finance\Booking\BookingKind;
use Vereinshafen\Finance\Category\CategoryKind;

final class StatementExportTest extends FinanceTestCase
{
    private const string CLUB = 'Segelverein Nordwind';
    private const string PERIOD = '2025-01-01-2025-12-31';

    /** The lines of the statement of the fixture: label and cents. */
    private const array LINES = [
        ['Beiträge Test', 7500],
        ['Ohne Kategorie', 1200],
        ['Bühne Test', -1780],
        ['Ohne Kategorie', -340],
    ];
    private const int INCOME = 8700;
    private const int EXPENSES = -2120;
    private const int SURPLUS = 6580;
    private const string TRANSFER = 'Umlage Jugend';
    private const int TRANSFER_CENTS = -5000;

    /** The account rows of the fixture with the account opened within the period: name, opening, income, expenses, transfers, closing. */
    private const array ACCOUNTS = [
        ['Festkasse', 300, 0, -100, 0, 200],
        ['Girokonto', 99900, 8700, -2120, 0, 106480],
    ];

    #[Test]
    public function EUR_05_Pdf(): void
    {
        $this->client->request('GET', '/finance/statement/pdf?' . $this->fixture());
        self::assertResponseStatusCodeSame(200);
        $response = $this->client->getResponse();
        self::assertStringStartsWith('application/pdf', (string) $response->headers->get('Content-Type'));
        $disposition = rawurldecode((string) $response->headers->get('Content-Disposition'));
        self::assertStringStartsWith('attachment;', $disposition);
        self::assertStringContainsString(self::PERIOD . '.pdf', $disposition);
        $pdf = (string) $this->client->getInternalResponse()->getContent();
        self::assertStringStartsWith('%PDF-', $pdf);

        $text = str_replace(["\u{A0}", "\u{202F}", "\u{2212}"], [' ', ' ', '-'], PdfText::of($pdf));
        $expected = [self::CLUB, 'Einnahmen-Überschuss-Rechnung', '01.01.2025', '31.12.2025', 'Verein', 'Sommerfest', self::TRANSFER, 'Seite 1 von 1'];
        foreach (self::LINES as [$label, $cents]) {
            array_push($expected, $label, self::euro($cents));
        }
        foreach ([self::INCOME, self::EXPENSES, self::SURPLUS, self::TRANSFER_CENTS] as $cents) {
            $expected[] = self::euro($cents);
        }
        foreach ($expected as $part) {
            self::assertStringContainsString($part, $text, 'The PDF reads: ' . $text);
        }
        self::assertMatchesRegularExpression('/(?<!\d)2 Buchungen.{0,80}Kategorie/su', $text, 'The PDF does not warn about the two bookings without category.');
    }

    #[Test]
    public function EUR_06_TableFile(): void
    {
        $this->client->request('GET', '/finance/statement/table?' . $this->fixture());
        self::assertResponseStatusCodeSame(200);
        $disposition = rawurldecode((string) $this->client->getResponse()->headers->get('Content-Disposition'));
        self::assertStringStartsWith('attachment;', $disposition);
        self::assertStringContainsString(self::PERIOD . '.xlsx', $disposition);
        $path = self::dataDir() . '/statement.xlsx';
        file_put_contents($path, $this->client->getInternalResponse()->getContent());
        $rows = array_map(static fn(Row $row): array => $row->toArray(), SpreadsheetFile::rows($path));

        // Label, then the amount as a number of euros, then the date of a transfer.
        $amounts = [];
        $transfers = [];
        foreach ($rows as $row) {
            $values = array_values(array_filter($row, static fn(mixed $value): bool => $value !== '' && $value !== null));
            $numbers = array_values(array_filter($values, static fn(mixed $value): bool => is_int($value) || is_float($value)));
            if (count($numbers) !== 1 || !is_string($values[0])) {
                continue;
            }
            $cents = (int) round($numbers[0] * 100);
            self::assertEqualsWithDelta($cents / 100, $numbers[0], 0.0000001, 'An amount is not an exact number of euros.');
            $amounts[] = [$values[0], $cents];
            $dates = array_values(array_filter($values, static fn(mixed $value): bool => $value instanceof DateTimeInterface));
            if ($dates !== []) {
                $transfers[] = [$values[0], $cents, $dates[0]->format('Y-m-d')];
            }
        }

        foreach (self::LINES as [$label, $cents]) {
            $found = array_filter($amounts, static fn(array $amount): bool => str_starts_with($amount[0], $label) && $amount[1] === $cents);
            self::assertCount(1, $found, sprintf('The file has not once the line "%s" with %d cents.', $label, $cents));
        }
        $sums = array_column($amounts, 1);
        foreach (['income' => self::INCOME, 'expenses' => self::EXPENSES, 'surplus' => self::SURPLUS] as $name => $cents) {
            self::assertContains($cents, $sums, sprintf('The file lacks the %s.', $name));
        }
        self::assertContains([self::TRANSFER, self::TRANSFER_CENTS, '2025-05-01'], $transfers, 'The file lacks the transfer with its date.');
    }

    /** @return iterable<string, array{string}> */
    public static function exports(): iterable
    {
        yield 'pdf' => ['pdf'];
        yield 'xlsx' => ['xlsx'];
    }

    #[Test]
    #[DataProvider('exports')]
    public function EUR_09_AccountsInExports(string $format): void
    {
        $query = $this->fixture();
        self::storeBooking(self::storeAccount('Festkasse', self::area('Sommerfest'), AccountKinds::CASH, 300, '2025-03-15'), -100, '2025-04-01');

        $this->client->request('GET', sprintf('/finance/statement/%s?%s', $format === 'pdf' ? 'pdf' : 'table', $query));
        self::assertResponseStatusCodeSame(200);
        $content = (string) $this->client->getInternalResponse()->getContent();
        $rows = $format === 'pdf' ? self::pdfAccountRows($content) : self::tableAccountRows($content);
        self::assertSame(self::ACCOUNTS, $rows);
    }

    /**
     * The rows after the heading "Anfangsbestand" that start with the name of an account of the fixture, each with the next five amounts.
     *
     * @return list<list<int|string>>
     */
    private static function pdfAccountRows(string $pdf): array
    {
        $text = str_replace(["\u{A0}", "\u{202F}", "\u{2212}"], [' ', ' ', '-'], PdfText::of($pdf));
        $start = strpos($text, 'Anfangsbestand');
        self::assertNotFalse($start, 'The PDF has no column "Anfangsbestand": ' . $text);
        $lines = array_values(array_filter(array_map(trim(...), explode("\n", substr($text, $start))), static fn(string $line): bool => $line !== ''));
        $names = array_column(self::ACCOUNTS, 0);
        $rows = [];
        foreach ($lines as $index => $line) {
            $name = array_values(array_filter($names, static fn(string $name): bool => str_starts_with($line, $name)))[0] ?? null;
            if ($name === null) {
                continue;
            }
            $amounts = [];
            foreach (array_slice($lines, $index + 1) as $next) {
                if (count($amounts) === 5) {
                    break;
                }
                if (preg_match('/^-?[\d.]+,\d{2} ?€$/u', $next) === 1) {
                    $amounts[] = Euro::parse($next)->cents;
                }
            }
            self::assertCount(5, $amounts, sprintf('The PDF row "%s" has not five amounts: %s', $name, $text));
            $rows[] = [$name, ...$amounts];
        }

        return $rows;
    }

    /**
     * The rows of the file that start with the name of an account of the fixture, each with its five numbers as cents.
     *
     * @return list<list<int|string>>
     */
    private static function tableAccountRows(string $content): array
    {
        $path = self::dataDir() . '/statement.xlsx';
        file_put_contents($path, $content);
        $names = array_column(self::ACCOUNTS, 0);
        $rows = [];
        foreach (SpreadsheetFile::rows($path) as $row) {
            $values = array_values(array_filter($row->toArray(), static fn(mixed $value): bool => $value !== '' && $value !== null));
            if ($values === [] || !is_string($values[0])) {
                continue;
            }
            $name = array_values(array_filter($names, static fn(string $name): bool => str_starts_with((string) $values[0], $name)))[0] ?? null;
            $numbers = array_values(array_filter($values, static fn(mixed $value): bool => is_int($value) || is_float($value)));
            if ($name === null || count($numbers) !== 5) {
                continue;
            }
            $rows[] = [$name, ...array_map(static fn(int|float $number): int => (int) round($number * 100), $numbers)];
        }

        return $rows;
    }

    /** Stores the bookings of the statement and returns the query of 2025 for "Verein" and "Sommerfest". */
    private function fixture(): string
    {
        self::service(Settings::class)->set('club.name', self::CLUB);
        [$club, $festival, $youth] = [self::area(), self::area('Sommerfest'), self::area('Jugend')];
        $giro = self::storeAccount(openedOn: '2024-01-01');
        $fees = self::storeCategory('Beiträge Test', CategoryKind::Income, 50);
        $stage = self::storeCategory('Bühne Test', CategoryKind::Expense, 51);
        self::storeBooking($giro, 5000, '2025-02-01', parts: [[$club, $fees, 5000]]);
        self::storeBooking($giro, 2500, '2025-03-01', parts: [[$festival, $fees, 2500]]);
        self::storeBooking($giro, -1780, '2025-04-01', parts: [[$club, $stage, -1780]]);
        self::storeBooking($giro, 1200, '2025-06-01', parts: [[$festival, null, 1200]]);
        self::storeBooking($giro, -340, '2025-07-01', parts: [[$club, null, -340]]);
        self::storeBooking($giro, 99900, '2024-12-31', parts: [[$club, $fees, 99900]]);
        self::storeBooking(null, 0, '2025-05-01', self::TRANSFER, parts: [[$club, null, self::TRANSFER_CENTS], [$youth, null, -self::TRANSFER_CENTS]], kind: BookingKind::AreaTransfer);

        return http_build_query(['from' => '2025-01-01', 'to' => '2025-12-31', 'areas' => [(int) $club->getId(), (int) $festival->getId()]]);
    }

    private static function euro(int $cents): string
    {
        return str_replace("\u{A0}", ' ', (new Euro($cents))->format());
    }
}
