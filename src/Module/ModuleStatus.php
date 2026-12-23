<?php

namespace Vereinshafen\Core\Module;

/** A module as the console and the module page show it. */
final readonly class ModuleStatus
{
    /**
     * @param ?string                     $id        null: a package that cannot be registered
     * @param ?string                     $message   the fault, or the reason a package was rejected
     * @param bool                        $extension the module requires another one
     * @param list<string>                $requires  names of the required modules
     * @param list<string>                $blockedBy names of the modules to switch on first
     * @param list<string>                $neededBy  names of the modules to switch off first
     * @param array<string, list<string>> $sources   the other servers the module loads from, by kind
     */
    public function __construct(
        public ?string $id,
        public string $package,
        public string $name,
        public string $description,
        public string $version,
        public ModuleCondition $condition,
        public ?string $message,
        public bool $extension,
        public array $requires,
        public array $blockedBy,
        public array $neededBy,
        public array $sources = [],
    ) {
    }
}
