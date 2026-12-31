<?php

namespace Vereinshafen\Layout\Api;

use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class MenuItem
{
    public function __construct(
        public TranslatableInterface $label,
        public string $route
    ) {
    }
}
