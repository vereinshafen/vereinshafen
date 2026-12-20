<?php

namespace Vereinshafen\Core\Listing;

use Closure;
use Doctrine\ORM\QueryBuilder;

final readonly class ListFilter
{
    /**
     * @param string                              $name     [a-z][a-z0-9_]*, key in the address: filters[<name>]
     * @param string                              $labelKey translation key in the list's domain
     * @param string                              $allKey   translation key of the empty choice ("Alle Status")
     * @param array<array-key, string>            $choices  value => finished label, in the order shown
     * @param Closure(QueryBuilder, string): void $apply    adds the condition for a chosen value
     */
    public function __construct(
        public string $name,
        public string $labelKey,
        public string $allKey,
        public array $choices,
        public Closure $apply,
    ) {
    }
}
