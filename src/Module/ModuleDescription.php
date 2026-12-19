<?php

namespace Vereinshafen\Core\Module;

/** What the manifest of a module says about it. */
final readonly class ModuleDescription
{
    /** @param class-string $bundle */
    public function __construct(public string $id, public string $version, public string $bundle)
    {
    }
}
