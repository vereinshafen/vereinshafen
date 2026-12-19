<?php

namespace Vereinshafen\Core\Listing;

final readonly class ListPage
{
    /** @param list<object> $rows */
    public function __construct(
        public array $rows,
        public int $total,
        public int $page,
        public int $pageCount,
        public string $sort,
    ) {
    }
}
