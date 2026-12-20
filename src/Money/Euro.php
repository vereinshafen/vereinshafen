<?php

namespace Vereinshafen\Core\Money;

/** An amount in euro as signed cents; reads and writes German notation (1.234,56 €). */
final readonly class Euro
{
    public function __construct(public int $cents)
    {
    }

    /**
     * @throws InvalidAmountException
     */
    public static function parse(string $text): self
    {
        $clean = trim(str_replace("\u{A0}", ' ', $text));
        $clean = trim(preg_replace('/\s*€$/u', '', $clean) ?? $clean);

        if (preg_match('/^(-?)(\d{1,13}|\d{1,3}(?:\.\d{3})+)(?:,(\d{1,2}))?$/', $clean, $m) !== 1) {
            throw new InvalidAmountException(sprintf('"%s" is not an amount.', $text));
        }

        $whole = str_replace('.', '', $m[2]);
        if (strlen($whole) > 13) {
            throw new InvalidAmountException(sprintf('"%s" is too large.', $text));
        }

        $cents = (int) $whole * 100 + (int) str_pad($m[3] ?? '', 2, '0');

        return new self($m[1] === '-' ? -$cents : $cents);
    }

    public function format(): string
    {
        $abs = abs($this->cents);

        return ($this->cents < 0 ? '-' : '')
            . number_format(intdiv($abs, 100), 0, ',', '.')
            . ',' . str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT)
            . "\u{A0}€";
    }
}
