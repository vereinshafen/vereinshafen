<?php

namespace Vereinshafen\User\Model;

use Symfony\Contracts\Translation\TranslatableInterface;

/** A right a subject or a module brings. Its name starts with "app." or with the id of the module. */
final readonly class Right
{
    public function __construct(
        public string $name,
        public TranslatableInterface $label,
        public bool $perArea = false,
        public ?TranslatableInterface $hint = null
    ) {
    }
}
