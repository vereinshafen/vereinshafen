<?php

namespace Vereinshafen\Finance\Intake;

use DateTimeImmutable;

final readonly class StatementBalance
{
    public function __construct(public int $cents, public DateTimeImmutable $on)
    {
    }
}
