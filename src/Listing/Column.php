<?php

namespace Vereinshafen\Core\Listing;

final readonly class Column
{
    /**
     * @param string      $name     used in the sort parameter
     * @param string      $labelKey translation key in the list's domain
     * @param string      $field    DQL expression, e.g. "a.name"
     * @param string|null $property property path on the row object, default $name
     * @param string|null $template Twig template for the cell, gets row and value
     */
    public function __construct(
        public string $name,
        public string $labelKey,
        public string $field,
        public ?string $property = null,
        public bool $searchable = false,
        public bool $sortable = false,
        public ?string $template = null,
    ) {
    }
}
