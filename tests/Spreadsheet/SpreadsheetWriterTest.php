<?php

namespace Vereinshafen\Core\Tests\Spreadsheet;

use DateTimeImmutable;
use DateTimeInterface;
use DOMDocument;
use DOMElement;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Vereinshafen\Core\Money\Euro;
use Vereinshafen\Core\Spreadsheet\SheetRow;
use Vereinshafen\Core\Spreadsheet\SpreadsheetWriter;
use Vereinshafen\Core\Tests\Support\SpreadsheetFile;

final class SpreadsheetWriterTest extends TestCase
{
    private const string EURO = '#,##0.00 "€"';

    #[Test]
    public function MEM_06_CellsKeepTheirType(): void
    {
        $header = ['Name', 'Geburtstag', 'E-Mail', 'Anzahl', 'Beitrag', 'Notiz'];
        // The empty cell stands between others, so a missing one would move them.
        $path = (new SpreadsheetWriter())->write('Mitglieder', $header, [
            ['Ankerberg, Svea', new DateTimeImmutable('1980-05-17'), null, 3, 12.5, '=1+1'],
        ]);

        try {
            $rows = SpreadsheetFile::rows($path);
            $sheet = file_get_contents('zip://' . $path . '#xl/worksheets/sheet1.xml');
        } finally {
            unlink($path);
        }

        self::assertCount(2, $rows);
        self::assertSame($header, $rows[0]->toArray());

        [$name, $birthday, , $count, $fee, $note] = $rows[1]->toArray();
        self::assertSame('Ankerberg, Svea', $name);
        self::assertInstanceOf(DateTimeInterface::class, $birthday, 'A date is a real date, not a text or a bare number.');
        self::assertSame('1980-05-17', $birthday->format('Y-m-d'));
        self::assertInstanceOf(EmptyCell::class, $rows[1]->cells[2], 'Null is an empty cell.');
        self::assertSame(3, $count);
        self::assertSame(12.5, $fee);
        self::assertSame('=1+1', $note);
        // The reader gives text and formula back alike, only the sheet itself tells them apart.
        self::assertIsString($sheet);
        self::assertStringNotContainsString('<f>', $sheet, 'A text starting with "=" is no formula.');
    }

    /** @return iterable<string, array{int}> cents */
    public static function euros(): iterable
    {
        yield '0,01 €' => [1];
        yield '-0,29 €' => [-29];
        yield '5,00 €' => [500];
        yield '12.345.678.901,23 €' => [1234567890123];
    }

    #[Test]
    #[DataProvider('euros')]
    public function EUR_06_EuroCellsAndRows(int $cents): void
    {
        $writer = new SpreadsheetWriter();
        $table = $writer->write('Kasse', ['Betrag'], [[new Euro($cents)]]);
        $sheet = $writer->writeRows('EÜR', [
            new SheetRow(['Summe', new Euro($cents)], bold: true),
            new SheetRow([]),
            new SheetRow(['Mitgliedsbeiträge', new Euro($cents)]),
        ], [1 => 40.0, 2 => 18.0]);

        try {
            $tableRows = SpreadsheetFile::rows($table);
            $sheetRows = SpreadsheetFile::rows($sheet);
            $tableCell = self::cellOf($table, 'A2');
            $sheetXml = self::xml($sheet, 'xl/worksheets/sheet1.xml');
            $cells = ['A1' => self::cellOf($sheet, 'A1'), 'B1' => self::cellOf($sheet, 'B1'), 'A3' => self::cellOf($sheet, 'A3'), 'B3' => self::cellOf($sheet, 'B3')];
        } finally {
            unlink($table);
            unlink($sheet);
        }

        // write(): an exact number cell with the euro format.
        self::assertInstanceOf(NumericCell::class, $tableRows[1]->cells[0], 'A euro value is a number cell.');
        self::assertSame($cents, (int) round((float) $tableRows[1]->cells[0]->getValue() * 100));
        self::assertSame((float) $cents / 100, (float) $tableCell['value'], 'The cell holds the exact amount.');
        self::assertSame(self::EURO, $tableCell['format']);

        // writeRows(): the rows in their order, the blank one left empty.
        self::assertCount(2, $sheetRows);
        self::assertSame('Summe', $sheetRows[0]->cells[0]->getValue());
        self::assertSame('Mitgliedsbeiträge', $sheetRows[1]->cells[0]->getValue());
        self::assertSame([], self::cellsOfRow($sheetXml, 2), 'The blank row holds a cell.');
        foreach (['B1', 'B3'] as $cell) {
            self::assertSame((float) $cents / 100, (float) $cells[$cell]['value'], $cell);
            self::assertSame(self::EURO, $cells[$cell]['format'], 'A euro cell keeps its euro format, also in a bold row: ' . $cell);
        }
        self::assertTrue($cells['A1']['bold'], 'A bold row is bold in every cell.');
        self::assertTrue($cells['B1']['bold'], 'A bold row is bold in every cell.');
        self::assertFalse($cells['A3']['bold']);
        self::assertFalse($cells['B3']['bold']);

        $widths = [];
        foreach ($sheetXml->getElementsByTagName('col') as $column) {
            for ($number = (int) $column->getAttribute('min'); $number <= (int) $column->getAttribute('max'); ++$number) {
                $widths[$number] = (float) $column->getAttribute('width');
            }
        }
        self::assertSame(40.0, $widths[1] ?? null);
        self::assertSame(18.0, $widths[2] ?? null);
    }

    private static function xml(string $path, string $entry): DOMDocument
    {
        $content = file_get_contents('zip://' . $path . '#' . $entry);
        self::assertIsString($content, $entry . ' is missing.');
        $document = new DOMDocument();
        self::assertTrue($document->loadXML($content));

        return $document;
    }

    /** @return list<string> the references of the cells written in this row of the sheet */
    private static function cellsOfRow(DOMDocument $sheet, int $row): array
    {
        $cells = [];
        foreach ($sheet->getElementsByTagName('c') as $cell) {
            if (preg_replace('/^[A-Z]+/', '', $cell->getAttribute('r')) === (string) $row) {
                $cells[] = $cell->getAttribute('r');
            }
        }

        return $cells;
    }

    /**
     * What the file says about one cell of the first sheet.
     *
     * @return array{value: string, format: string|null, bold: bool}
     */
    private static function cellOf(string $path, string $reference): array
    {
        $sheet = self::xml($path, 'xl/worksheets/sheet1.xml');
        $found = null;
        foreach ($sheet->getElementsByTagName('c') as $cell) {
            if ($cell->getAttribute('r') === $reference) {
                $found = $cell;
            }
        }
        self::assertInstanceOf(DOMElement::class, $found, 'There is no cell ' . $reference . '.');
        $value = $found->getElementsByTagName('v')->item(0)->textContent ?? $found->textContent;

        $styles = self::xml($path, 'xl/styles.xml');
        $formats = [];
        foreach ($styles->getElementsByTagName('numFmt') as $format) {
            $formats[(int) $format->getAttribute('numFmtId')] = $format->getAttribute('formatCode');
        }
        $styleList = $styles->getElementsByTagName('cellXfs')->item(0);
        self::assertInstanceOf(DOMElement::class, $styleList);
        $style = $styleList->getElementsByTagName('xf')->item((int) $found->getAttribute('s'));
        self::assertInstanceOf(DOMElement::class, $style);
        $fonts = $styles->getElementsByTagName('fonts')->item(0);
        self::assertInstanceOf(DOMElement::class, $fonts);
        $font = $fonts->getElementsByTagName('font')->item((int) $style->getAttribute('fontId'));
        self::assertInstanceOf(DOMElement::class, $font);

        return [
            'value' => $value,
            'format' => $formats[(int) $style->getAttribute('numFmtId')] ?? null,
            'bold' => $font->getElementsByTagName('b')->length > 0,
        ];
    }
}
