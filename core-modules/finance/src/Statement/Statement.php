<?php

namespace Vereinshafen\Finance\Statement;

final readonly class Statement
{
    /**
     * @param list<StatementGroup>   $groups    one group when not by sphere; else one per sphere with lines, then a
     *                                          group without sphere holding the parts without category
     * @param list<StatementLine>    $transfers by date, lines that come to 0 in the selection left out
     * @param list<StatementAccount> $accounts  by name; the accounts of the selected areas opened until the end
     */
    public function __construct(
        public StatementQuery $query,
        public bool $bySphere,
        public array $groups,
        public array $transfers,
        public int $uncategorisedBookings,
        public array $accounts,
    ) {
    }

    public function incomeCents(): int
    {
        return array_sum(array_map(static fn(StatementGroup $group): int => $group->incomeCents(), $this->groups));
    }

    public function expenseCents(): int
    {
        return array_sum(array_map(static fn(StatementGroup $group): int => $group->expenseCents(), $this->groups));
    }

    public function surplusCents(): int
    {
        return $this->incomeCents() + $this->expenseCents();
    }

    public function transferCents(): int
    {
        return array_sum(array_map(static fn(StatementLine $line): int => $line->cents, $this->transfers));
    }

    /** @return list<string> refs of every income and expense line */
    public function refs(): array
    {
        return array_merge(...array_map(static fn(StatementGroup $group): array => $group->refs(), $this->groups));
    }
}
