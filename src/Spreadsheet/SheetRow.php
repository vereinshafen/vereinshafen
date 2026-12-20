<?php

namespace Vereinshafen\Core\Spreadsheet;

use DateTimeImmutable;
use Vereinshafen\Core\Money\Euro;

/** One row of a sheet written by SpreadsheetWriter::writeRows(); an empty list of cells is a blank row. */
final readonly class SheetRow
{
    /** @param list<string|int|float|DateTimeImmutable|Euro|null> $cells */
    public function __construct(public array $cells, public bool $bold = false)
    {
    }
}
