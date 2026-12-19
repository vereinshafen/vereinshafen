<?php

namespace Vereinshafen\Core\Listing;

use Closure;

final readonly class ListDefinition
{
    public const int PAGE_SIZE = 25;

    /**
     * @param list<Column>                   $columns
     * @param string                         $defaultSort a sortable column name, "-" prefix for descending
     * @param (Closure(object): string)|null $rowLink
     */
    public function __construct(
        public string $domain,
        public array $columns,
        public string $defaultSort,
        public ?Closure $rowLink = null,
        public string $emptyKey = 'list.empty',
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
}
