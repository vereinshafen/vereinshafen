<?php

namespace Vereinshafen\Core\Spreadsheet;

use DateTimeImmutable;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Throwable;

#[Autoconfigure(public: true)]
final class SpreadsheetWriter
{
    /**
     * One sheet with a bold header row. A text is always text (detectFormulas: false), a DateTimeImmutable a real
     * date (dd.mm.yyyy), null an empty cell.
     *
     * @param list<string>                                            $header
     * @param iterable<list<string|int|float|DateTimeImmutable|null>> $rows
     *
     * @return string path of a temporary file
     */
    public function write(string $sheet, array $header, iterable $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'vh-sheet-');
        if ($path === false) {
            throw new RuntimeException('No temporary file for the spreadsheet.');
        }

        $writer = new Writer();
        $dateStyle = (new Style())->withFormat('dd.mm.yyyy');

        // OpenSpout writes a float as text with PHP's precision, which would round it (14 digits by default).
        $precision = ini_set('precision', '-1');

        try {
            $writer->openToFile($path);
            $writer->getCurrentSheet()->setName($sheet);
            $writer->addRow(Row::fromValuesWithStyle($header, (new Style())->withFontBold(true), detectFormulas: false));
            foreach ($rows as $row) {
                $cells = [];
                foreach ($row as $value) {
                    $cells[] = $value instanceof DateTimeImmutable
                        ? Cell::fromValue($value, $dateStyle)
                        : Cell::fromValue($value, detectFormulas: false);
                }
                $writer->addRow(new Row($cells));
            }
        } catch (Throwable $e) {
            @unlink($path);
            throw $e;
        } finally {
            $writer->close();
            if ($precision !== false) {
                ini_set('precision', $precision);
            }
        }

        return $path;
    }
}
