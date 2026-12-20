<?php

namespace Vereinshafen\Core\Module;

/** What the manifest of a module says about it. */
final readonly class ModuleDescription
{
    /**
     * @param class-string $bundle
     * @param list<string> $requires
     * @param list<string> $optional
     */
    public function __construct(
        public string $id,
        public string $version,
        public string $bundle,
        public array $requires = [],
        public array $optional = [],
        public string $name = '',
        public string $description = '',
    ) {
    }
}
