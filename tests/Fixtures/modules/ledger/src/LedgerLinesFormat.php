<?php

namespace Vereinshafen\Fixture\Ledger;

use DateTimeImmutable;
use Vereinshafen\Finance\Import\FileFormatInterface;
use Vereinshafen\Finance\Import\ParsedStatement;
use Vereinshafen\Finance\Import\UnreadableFileException;
use Vereinshafen\Finance\Intake\IncomingBooking;

/**
 * The file format of the ledger kind: a first line "LEDGER-LINES <number>",
 * then one booking per line as "<date>;<signed cents>;<other party>;<purpose>".
 */
final class LedgerLinesFormat implements FileFormatInterface
{
    private const string MARK = 'LEDGER-LINES';

    public function key(): string
    {
        return 'ledger_lines';
    }

    public function label(): string
    {
        return 'format.ledger_lines';
    }

    public function recognises(string $fileName, string $head): bool
    {
        return str_starts_with($head, self::MARK);
    }

    public function fits(string $kind): bool
    {
        return $kind === 'ledger';
    }

    public function parse(string $path): ParsedStatement
    {
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false || $lines === []) {
            throw new UnreadableFileException('import.unreadable.broken_file', ['%detail%' => 'empty']);
        }
        $identifier = trim(substr(array_shift($lines), strlen(self::MARK)));
        $bookings = [];
        foreach ($lines as $number => $line) {
            [$date, $cents, $counterparty, $purpose] = explode(';', $line) + ['', '0', '', ''];
            $bookings[] = new IncomingBooking('ledger:' . ($number + 2), new DateTimeImmutable($date), null, (int) $cents, $counterparty, '', $purpose);
        }

        return new ParsedStatement($identifier === '' ? null : $identifier, $bookings, [], null);
    }
}
