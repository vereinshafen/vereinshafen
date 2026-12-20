<?php

namespace Vereinshafen\Finance\Statement;

use DateTimeImmutable;

/**
 * One number of the statement. ref names what is counted in it:
 * 'c<category id>', 'ni' / 'ne' (parts without category, positive / negative),
 * 't<booking id>' (one movement of the transfers section, named by the lower id of its two sides),
 * 't' (every transfer, only as a link ref).
 */
final readonly class StatementLine
{
    public const string NO_CATEGORY_INCOME = 'ni';
    public const string NO_CATEGORY_EXPENSE = 'ne';
    public const string TRANSFERS = 't';

    public function __construct(
        public string $ref,
        public string $label,
        public int $cents,
        public int $bookings,
        public ?DateTimeImmutable $date = null,
    ) {
    }
}
