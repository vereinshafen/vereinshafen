<?php

namespace Vereinshafen\Fixture\ImportFormat;

use DateTimeImmutable;
use Vereinshafen\Finance\Account\AccountKind;
use Vereinshafen\Finance\Import\FileFormatInterface;
use Vereinshafen\Finance\Import\ParsedStatement;
use Vereinshafen\Finance\Import\UnreadableFileException;
use Vereinshafen\Finance\Intake\IncomingBooking;

/**
 * A file format of an extension: a first line "VEREINSHAFEN-LINES <IBAN>",
 * then one booking per line as "<date>;<signed cents>;<other party>;<purpose>".
 */
final class LinesFormat implements FileFormatInterface
{
    private const string MARK = 'VEREINSHAFEN-LINES';

    public function key(): string
    {
        return 'fixture_lines';
    }

    public function label(): string
    {
        return 'format.lines';
    }

    public function recognises(string $fileName, string $head): bool
    {
        return str_starts_with($head, self::MARK);
    }

    public function fits(AccountKind $kind): bool
    {
        return $kind === AccountKind::Bank;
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
            $bookings[] = new IncomingBooking('lines:' . ($number + 2), new DateTimeImmutable($date), null, (int) $cents, $counterparty, '', $purpose);
        }

        return new ParsedStatement($identifier === '' ? null : $identifier, $bookings, [], null);
    }
}
