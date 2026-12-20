<?php

namespace Vereinshafen\Core\Module;

/** The one place that finds modules. */
interface ModuleSourceInterface
{
    /**
     * Of several copies of a package the folder recorded in $state wins, otherwise the first by name; a delivered package wins over every copy.
     *
     * @return array<string, InstalledModule> by package name, delivered ones first; runs no code of a module and hashes nothing
     */
    public function packages(?ModuleState $state = null): array;

    /** @return array<string, string> folder (modules/<name>) => why it is not used: a copy of a delivered package, a package that is there twice, no usable composer.json; the copies packages($state) leaves out */
    public function unused(?ModuleState $state = null): array;

    /** @return array<string, string> folder (core-modules/<name>) => why it is no core module: no usable composer.json */
    public function brokenCore(): array;
}
