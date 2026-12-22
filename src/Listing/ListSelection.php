<?php

namespace Vereinshafen\Core\Listing;

final class ListSelection
{
    /**
     * @param list<int>|null          $ticked  null: all hits of $search and $filters
     * @param array<array-key, mixed> $filters
     */
    public function __construct(
        private readonly ListProviderInterface $list,
        private readonly ListQuery $query,
        private readonly ?array $ticked,
        private readonly string $search = '',
        private readonly array $filters = [],
    ) {
    }

    public function isAllHits(): bool
    {
        return $this->ticked === null;
    }

    /** @return list<int> ticked ids that the list's own query still yields, or every hit of search and filters; ascending */
    public function ids(): array
    {
        if ($this->ticked === []) {
            return [];
        }

        return $this->query->ids(
            $this->list->definition(),
            $this->list->queryBuilder(),
            $this->ticked === null ? $this->search : '',
            $this->ticked === null ? $this->filters : [],
            $this->ticked,
        );
    }
}
