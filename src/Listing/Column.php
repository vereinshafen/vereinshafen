<?php

namespace Vereinshafen\Core\Listing;

use Closure;

final readonly class Column
{
    /**
     * @param string       $name        used in the sort parameter
     * @param string       $labelKey    translation key in the list's domain
     * @param string       $field       DQL expression, e.g. "a.name"
     * @param string|null  $property    property path on the row object, default $name
     * @param string|null  $template    Twig template for the cell, gets row and value
     * @param bool         $listed      false: not a column of the page (export only)
     * @param bool         $exported    false: not in the export
     * @param string|null  $label       literal heading, shown instead of the translated $labelKey
     * @param Closure|null $value       (object $row): mixed, replaces the property path
     * @param Closure|null $exportValue (object $row): string|int|float|DateTimeImmutable|null, default: as on the page
     * @param string|null  $sortField   DQL expression for the order and for "empty last", default $field
     * @param bool         $action      a column of buttons: its heading is visually hidden and its cells have no data-label
     */
    public function __construct(
        public string $name,
        public string $labelKey,
        public string $field,
        public ?string $property = null,
        public bool $searchable = false,
        public bool $sortable = false,
        public ?string $template = null,
        public bool $listed = true,
        public bool $exported = true,
        public ?string $label = null,
        public ?Closure $value = null,
        public ?Closure $exportValue = null,
        public bool $action = false,
        public ?string $sortField = null,
    ) {
    }
}
