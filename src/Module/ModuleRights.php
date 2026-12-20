<?php

namespace Vereinshafen\Core\Module;

use Vereinshafen\Core\Access\RightProviderInterface;

/** The rights the loaded modules declare. */
final readonly class ModuleRights implements RightProviderInterface
{
    public function __construct(private ModuleSet $modules)
    {
    }

    public function rights(): iterable
    {
        foreach ($this->modules->loaded() as $manifest) {
            yield from $manifest->rights();
        }
    }
}
