<?php

namespace Vereinshafen\Finance\Account;

use DateTimeImmutable;

/** The balance computed for the day of an import's closing balance, next to the stated one. */
final readonly class BalanceCheck
{
    public function __construct(public DateTimeImmutable $on, public int $computedCents, public int $statedCents)
    {
    }

    public function matches(): bool
    {
        return $this->computedCents === $this->statedCents;
    }

    /** Computed minus stated. */
    public function differenceCents(): int
    {
        return $this->computedCents - $this->statedCents;
    }
}
