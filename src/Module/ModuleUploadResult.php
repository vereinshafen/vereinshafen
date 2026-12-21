<?php

namespace Vereinshafen\Core\Module;

/** What an upload did. */
final readonly class ModuleUploadResult
{
    /**
     * @param string $id       id of the uploaded module
     * @param string $name     its name as the module page shows it
     * @param string $version  version from its composer.json
     * @param bool   $replaced true when a module of the same package was there and its folder was replaced
     */
    public function __construct(public string $id, public string $name, public string $version, public bool $replaced)
    {
    }
}
