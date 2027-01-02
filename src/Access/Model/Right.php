<?php

namespace Vereinshafen\Access\Model;

use Symfony\Contracts\Translation\TranslatableInterface;

/** A right a subject or a module brings. Its name starts with "app." or with the id of the module.
 * A right that is `perArea` holds in the areas of a role's grants; any other only through a role granted everywhere. */
final readonly class Right
{
    public function __construct(
        public string $name,
        public TranslatableInterface $label,
        public ?TranslatableInterface $hint = null,
        public bool $perArea = false
    ) {
    }
}
