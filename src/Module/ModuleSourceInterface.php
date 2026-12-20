<?php

namespace Vereinshafen\Core\Module;

/** The one place that finds modules. */
interface ModuleSourceInterface
{
    /** @return array<string, InstalledModule> by package name, delivered ones first; runs no code of a module and hashes nothing */
    public function packages(): array;

    /** @return array<string, string> folder (modules/<name>) => why it is not used: a copy of a delivered package, a package that is there twice, no usable composer.json */
    public function unused(): array;
}
