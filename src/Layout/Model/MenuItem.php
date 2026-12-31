<?php

namespace Vereinshafen\Layout\Model;

use Symfony\Contracts\Translation\TranslatableInterface;

final readonly class MenuItem
{
    public function __construct(
        public TranslatableInterface $label,
        public string $route
    ) {
    }
}
