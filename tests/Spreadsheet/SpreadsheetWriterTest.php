<?php

namespace Vereinshafen\Core\Tests\Spreadsheet;

use DateTimeImmutable;
use DateTimeInterface;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Vereinshafen\Core\Spreadsheet\SpreadsheetWriter;
use Vereinshafen\Core\Tests\Support\SpreadsheetFile;

final class SpreadsheetWriterTest extends TestCase
{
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
}
