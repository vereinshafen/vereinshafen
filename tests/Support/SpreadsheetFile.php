<?php

namespace Vereinshafen\Core\Tests\Support;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;

/** Reads a written table file back. */
final class SpreadsheetFile
{
    /** @return list<Row> */
    public static function rows(string $path): array
    {
        $rows = [];
        $reader = new Reader(new Options(SHOULD_FORMAT_DATES: false));
        $reader->open($path);
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = $row;
                }
            }
        } finally {
            $reader->close();
        }

        return $rows;
    }
}
