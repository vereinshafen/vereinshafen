<?php

namespace Vereinshafen\Finance\Statement;

use DateTimeImmutable;
use Vereinshafen\Core\Access\AreaSelection;

/** Both days are included; the areas are already reduced to those the account may read. */
final readonly class StatementQuery
{
    public function __construct(public DateTimeImmutable $from, public DateTimeImmutable $to, public AreaSelection $areas)
    {
    }
}
