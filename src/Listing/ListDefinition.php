<?php

namespace Vereinshafen\Core\Listing;

use Closure;

final readonly class ListDefinition
{
    public const int PAGE_SIZE = 25;

    /**
     * @param list<Column>                       $columns
     * @param string                             $defaultSort  a sortable column name, "-" prefix for descending
     * @param (Closure(object): string)|null     $rowLink
     * @param list<ListFilter>                   $filters
     * @param list<string>                       $searchFields further DQL expressions the search covers
     * @param (Closure(list<object>): void)|null $loadRows     loads related rows once per page or export
     * @param string|null                        $exportKey    translation key naming file and sheet; null: no export
     * @param BulkAction|null                    $bulk         the action on selected rows; null: none
     */
    public function __construct(
        public string $domain,
        public array $columns,
        public string $defaultSort,
        public ?Closure $rowLink = null,
        public string $emptyKey = 'list.empty',
        public array $filters = [],
        public array $searchFields = [],
        public ?Closure $loadRows = null,
        public ?string $exportKey = null,
        public ?BulkAction $bulk = null,
    ) {
    }

    public function column(string $name): ?Column
    {
        foreach ($this->columns as $column) {
            if ($column->name === $name) {
                return $column;
            }
        }

        return null;
    }

    /**
     * Only known filters with one of their choices; everything else from the address is dropped.
     *
     * @param array<array-key, mixed> $raw
     *
     * @return array<string, string>
     */
    public function activeFilters(array $raw): array
    {
        $active = [];
        foreach ($this->filters as $filter) {
            $value = $raw[$filter->name] ?? null;
            if (is_string($value) && array_key_exists($value, $filter->choices)) {
                $active[$filter->name] = $value;
            }
        }

        return $active;
    }
}
