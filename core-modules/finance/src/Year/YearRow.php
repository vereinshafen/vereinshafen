<?php

namespace Vereinshafen\Finance\Year;

use DateTimeImmutable;

final readonly class YearRow
{
    public function __construct(
        public int $year,
        public ?DateTimeImmutable $closedAt,
        /** The key of the principal. */
        public ?string $closedBy,
    ) {
    }
}
