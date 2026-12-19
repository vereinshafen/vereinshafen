<?php

namespace Vereinshafen\Core\Module;

/** The one place that finds module packages. */
interface ModuleSourceInterface
{
    /** @return array<string, InstalledModule> by package name; runs no code of a module */
    public function packages(): array;
}
