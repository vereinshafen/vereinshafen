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
use Vereinshafen\Core\Money\Euro;

#[Autoconfigure(public: true)]
final class SpreadsheetWriter
{
    private const string EURO_FORMAT = '#,##0.00 "€"';
    private const string DATE_FORMAT = 'dd.mm.yyyy';

    /**
     * One sheet with a bold header row. A text is always text (detectFormulas: false), a DateTimeImmutable a real
     * date (dd.mm.yyyy), a Euro a number cell with the euro format, null an empty cell.
     *
     * @param list<string>                                                 $header
     * @param iterable<list<string|int|float|DateTimeImmutable|Euro|null>> $rows
     *
     * @return string path of a temporary file
     */
    public function write(string $sheet, array $header, iterable $rows): string
    {
        return $this->build($sheet, function (Writer $writer, array &$styles) use ($header, $rows): void {
            $writer->addRow(Row::fromValuesWithStyle($header, new Style()->withFontBold(true), detectFormulas: false));
            foreach ($rows as $row) {
                $writer->addRow($this->row($row, false, $styles));
            }
        });
    }

    /**
     * One sheet without a fixed header; bold rows are bold in every cell, a Euro cell keeps its euro format.
     *
     * @param iterable<SheetRow>        $rows
     * @param array<int<1, max>, float> $widths column number from 1 => width in characters
     *
     * @return string path of a temporary .xlsx file; the caller deletes it
     */
    public function writeRows(string $sheet, iterable $rows, array $widths = []): string
    {
        return $this->build($sheet, function (Writer $writer, array &$styles) use ($rows, $widths): void {
            foreach ($rows as $row) {
                $writer->addRow($this->row($row->cells, $row->bold, $styles));
            }
            foreach ($widths as $column => $width) {
                $writer->getCurrentSheet()->setColumnWidth($width, $column);
            }
        });
    }

    /** @param callable(Writer, array<string, Style>): void $fill */
    private function build(string $sheet, callable $fill): string
    {
        $path = tempnam(sys_get_temp_dir(), 'vh-sheet-');
        if ($path === false) {
            throw new RuntimeException('No temporary file for the spreadsheet.');
        }

        $writer = new Writer();
        $styles = [];

        // OpenSpout writes a float as text with PHP's precision, which would round it (14 digits by default).
        $precision = ini_set('precision', '-1');

        try {
            $writer->openToFile($path);
            $writer->getCurrentSheet()->setName($sheet);
            $fill($writer, $styles);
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

    /**
     * @param list<string|int|float|DateTimeImmutable|Euro|null> $values
     * @param array<string, Style>                               $styles one style object per kind and file
     */
    private function row(array $values, bool $bold, array &$styles): Row
    {
        $cells = [];
        foreach ($values as $value) {
            if ($value instanceof Euro) {
                $cells[] = Cell::fromValue($value->cents / 100, $this->style($styles, 'euro', $bold, self::EURO_FORMAT));
            } elseif ($value instanceof DateTimeImmutable) {
                $cells[] = Cell::fromValue($value, $this->style($styles, 'date', $bold, self::DATE_FORMAT));
            } else {
                $cells[] = Cell::fromValue($value, $bold ? $this->style($styles, 'text', true, null) : null, detectFormulas: false);
            }
        }

        return new Row($cells);
    }

    /** @param array<string, Style> $styles */
    private function style(array &$styles, string $kind, bool $bold, ?string $format): Style
    {
        $key = $kind . ($bold ? '-bold' : '');
        if (!isset($styles[$key])) {
            $style = new Style();
            if ($bold) {
                $style = $style->withFontBold(true);
            }
            $styles[$key] = $format === null ? $style : $style->withFormat($format);
        }

        return $styles[$key];
    }
}
