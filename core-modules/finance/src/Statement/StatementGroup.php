<?php

namespace Vereinshafen\Finance\Statement;

use Vereinshafen\Finance\Category\TaxSphere;

/** Income and expenses of one sphere, or of the whole statement when it isn't grouped by sphere. */
final readonly class StatementGroup
{
    /**
     * @param list<StatementLine> $income
     * @param list<StatementLine> $expenses
     */
    public function __construct(public ?TaxSphere $sphere, public array $income, public array $expenses)
    {
    }

    public function incomeCents(): int
    {
        return array_sum(array_map(static fn(StatementLine $line): int => $line->cents, $this->income));
    }

    public function expenseCents(): int
    {
        return array_sum(array_map(static fn(StatementLine $line): int => $line->cents, $this->expenses));
    }

    public function surplusCents(): int
    {
        return $this->incomeCents() + $this->expenseCents();
    }

    /** @return list<string> the refs of all lines; with $income true / false only that side */
    public function refs(?bool $income = null): array
    {
        $lines = match ($income) {
            true => $this->income,
            false => $this->expenses,
            null => [...$this->income, ...$this->expenses],
        };

        return array_map(static fn(StatementLine $line): string => $line->ref, $lines);
    }
}
