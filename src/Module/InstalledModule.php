<?php

namespace Vereinshafen\Module;

/**
 * One folder of the modules directory with a usable composer.json.
 */
final readonly class InstalledModule
{
    /**
     * @param string                $id      extra.vereinshafen.id: small letters, digits and hyphens
     * @param string                $folder  absolute path of the folder
     * @param string                $bundle  extra.vereinshafen.bundle
     * @param array<string, string> $psr4    autoload.psr-4 of its composer.json, paths relative to the folder
     * @param bool                  $enabled its id stands in enabled.json
     */
    public function __construct(
        public string $id,
        public string $folder,
        public string $bundle,
        public array $psr4,
        public bool $enabled
    ) {
    }
}
