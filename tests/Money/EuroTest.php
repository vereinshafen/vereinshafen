<?php

namespace Vereinshafen\Core\Tests\Money;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Vereinshafen\Core\Money\Euro;
use Vereinshafen\Core\Money\InvalidAmountException;

final class EuroTest extends TestCase
{
    /** @param int|null $cents null: the text is refused */
    #[Test]
    #[DataProvider('amounts')]
    public function MEM_03_GermanAmounts(string $text, ?int $cents, ?string $formatted = null): void
    {
        if ($cents === null) {
            $this->expectException(InvalidAmountException::class);
        }

        $euro = Euro::parse($text);

        self::assertSame($cents, $euro->cents);
        if ($formatted !== null) {
            self::assertSame($formatted, $euro->format());
        }
        self::assertSame($cents, Euro::parse($euro->format())->cents, 'The written amount is read as the same amount.');
    }

    /** @return iterable<string, array{0: string, 1: int|null, 2?: string}> */
    public static function amounts(): iterable
    {
        yield 'whole euros' => ['1234', 123400, "1.234,00\u{A0}€"];
        yield 'one decimal' => ['1234,5', 123450, "1.234,50\u{A0}€"];
        yield 'grouped with cents' => ['1.234,56', 123456, "1.234,56\u{A0}€"];
        yield 'with the sign' => ['1.234,56 €', 123456, "1.234,56\u{A0}€"];
        yield 'zero' => ['0', 0, "0,00\u{A0}€"];
        yield 'less than a euro' => ['0,05', 5, "0,05\u{A0}€"];
        yield 'several groups' => ['1.234.567,89', 123456789, "1.234.567,89\u{A0}€"];
        yield 'negative' => ['-1.234,56', -123456];
        yield 'negative, less than a euro' => ['-0,05', -5];
        yield '13 digits, to the cent' => ['9999999999999,99', 999999999999999, "9.999.999.999.999,99\u{A0}€"];

        yield 'a dot as decimal sign' => ['1.5', null];
        yield 'three decimals' => ['1,234', null];
        yield 'English notation' => ['1,234.56', null];
        yield 'wrong groups' => ['12.34,56', null];
        yield '14 digits' => ['12345678901234', null];
        yield 'no number' => ['zwölf', null];
        yield 'empty' => ['', null];
    }
}
