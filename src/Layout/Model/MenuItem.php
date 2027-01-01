<?php

namespace Vereinshafen\Layout\Model;

use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class MenuItem
{
    /**
     * @param ?string $parent route of the entry this one stands under, such as "settings"
     */
    public function __construct(
        public TranslatableInterface $label,
        public string $route,
        public ?string $parent = null
    ) {
    }
}
