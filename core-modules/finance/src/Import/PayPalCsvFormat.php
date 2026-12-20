<?php

namespace Vereinshafen\Finance\Import;

use DateTimeImmutable;
use League\Csv\Exception as CsvException;
use League\Csv\Reader;
use Vereinshafen\Finance\Account\AccountKind;
use Vereinshafen\Finance\Intake\IncomingBooking;
use Vereinshafen\Finance\Intake\IncomingPart;
use Vereinshafen\Finance\Intake\StatementBalance;

/** The activity download of PayPal (CSV, German or English). */
final class PayPalCsvFormat implements FileFormatInterface
{
    public function key(): string
    {
        return 'paypal_csv';
    }

    public function label(): string
    {
        return 'import.format.paypal_csv';
    }

    public function recognises(string $fileName, string $head): bool
    {
        return strtolower(pathinfo($fileName, PATHINFO_EXTENSION)) === 'csv'
            && (str_contains($head, 'Transaktionscode') || str_contains($head, 'Transaction ID'));
    }

    public function fits(AccountKind $kind): bool
    {
        return $kind === AccountKind::Paypal;
    }

    public function parse(string $path): ParsedStatement
    {
        try {
            $reader = Reader::from($path, 'r');
            $reader->setHeaderOffset(0);
            $header = array_values(array_map(trim(...), $reader->getHeader()));
            if (!mb_check_encoding(implode("\n", $header), 'UTF-8')) {
                throw new UnreadableFileException('import.unreadable.broken_file', ['%detail%' => 'UTF-8']);
            }
            [$german, $map] = PayPalColumns::map($header);
            foreach (PayPalColumns::REQUIRED as $column) {
                if (!isset($map[$column])) {
                    throw new UnreadableFileException('import.unreadable.missing_column', ['%column%' => $column]);
                }
            }

            $bookings = $unreadable = [];
            $closing = null;
            $latest = '';
            foreach ($reader->getRecords($header) as $offset => $record) {
                $line = $offset + 1;
                $get = static fn(string $column): ?string => isset($map[$column]) ? $record[$map[$column]] ?? null : null;
                $entry = $this->readRow($get, $german, $line);
                if ($entry instanceof UnreadableEntry) {
                    $unreadable[] = $entry;
                    continue;
                }
                [$booking, $time, $balance] = $entry;
                $bookings[] = $booking;
                $key = $booking->bookedOn->format('Ymd') . ' ' . $time . ' ' . sprintf('%09d', $line);
                if ($key > $latest) {
                    $latest = $key;
                    $cents = $balance === null ? null : self::amount($balance, $german);
                    $closing = $cents === null ? null : new StatementBalance($cents, $booking->bookedOn);
                }
            }
        } catch (CsvException $exception) {
            throw new UnreadableFileException('import.unreadable.broken_file', ['%detail%' => $exception->getMessage()]);
        }

        return new ParsedStatement(null, $bookings, $unreadable, $closing);
    }

    /**
     * @param callable(string): ?string $get
     *
     * @return UnreadableEntry|array{IncomingBooking, string, ?string}
     */
    private function readRow(callable $get, bool $german, int $line): UnreadableEntry|array
    {
        foreach (PayPalColumns::REQUIRED as $column) {
            if ($get($column) === null) {
                return new UnreadableEntry($line, 'import.unreadable.short_row');
            }
        }
        $impact = $get('Balance Impact');
        $credit = match (true) {
            $impact === null => null,
            in_array($impact, ['Credit', 'Haben'], true) => true,
            in_array($impact, ['Debit', 'Soll'], true) => false,
            $impact === 'Memo' => 'memo',
            default => 'other',
        };
        if ($credit === 'memo') {
            return new UnreadableEntry($line, 'import.unreadable.memo');
        }
        if ($credit === 'other') {
            return new UnreadableEntry($line, 'import.unreadable.balance_impact', ['%value%' => $impact]);
        }
        $currency = (string) $get('Currency');
        if ($currency !== 'EUR') {
            return new UnreadableEntry($line, 'import.unreadable.currency', ['%currency%' => $currency]);
        }
        $date = DateTimeImmutable::createFromFormat($german ? '!d.m.Y' : '!n/j/Y', (string) $get('Date'));
        if ($date === false) {
            return new UnreadableEntry($line, 'import.unreadable.no_date');
        }
        $gross = self::amount((string) $get('Gross'), $german);
        $fee = self::amount((string) $get('Fee'), $german);
        $net = self::amount((string) $get('Net'), $german);
        if ($gross === null || $fee === null || $net === null) {
            return new UnreadableEntry($line, 'import.unreadable.no_amount');
        }
        $credit ??= $net >= 0;

        $name = trim((string) $get('Name'));
        $other = trim((string) $get($credit ? 'From Email Address' : 'To Email Address'));
        $purpose = '';
        foreach (['Subject', 'Item Title', 'Note', 'Type'] as $column) {
            $purpose = trim((string) $get($column));
            if ($purpose !== '') {
                break;
            }
        }
        $parts = $fee === 0 ? [] : [new IncomingPart($gross), new IncomingPart($fee, 'fee')];
        $booking = new IncomingBooking((string) $get('Transaction ID'), $date, null, $net, $name !== '' ? $name : $other, $other, $purpose, $parts);
        $balance = trim((string) $get('Balance'));

        return [$booking, trim((string) $get('Time')), $balance === '' ? null : $balance];
    }

    private static function amount(string $text, bool $german): ?int
    {
        $text = trim($text);
        $text = $german ? str_replace(',', '.', str_replace('.', '', $text)) : str_replace(',', '', $text);
        if (preg_match('/^(-?)(\d+)\.(\d{2})$/', $text, $m) !== 1) {
            return null;
        }
        $cents = (int) $m[2] * 100 + (int) $m[3];

        return $m[1] === '-' ? -$cents : $cents;
    }
}
