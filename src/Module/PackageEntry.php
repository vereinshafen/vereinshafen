<?php

namespace Vereinshafen\Core\Module;

/** A package installed by command, repeated in a fresh container. */
final readonly class PackageEntry
{
    /** @param array{type: string, url: string}|null $repository type is a Composer repository type */
    public function __construct(
        public string $package,
        public string $constraint,
        public ?array $repository = null,
        public ?string $error = null,
    ) {
    }
}
