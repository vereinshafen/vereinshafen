<?php

namespace Vereinshafen\Core\Module;

final readonly class InstalledModule
{
    /**
     * @param string $path      real path of the package root
     * @param string $manifest  class name from extra.vereinshafen.module
     * @param string $reference changes whenever the installed files change (version@reference)
     */
    public function __construct(
        public string $package,
        public string $path,
        public string $manifest,
        public string $reference,
    ) {
    }
}
