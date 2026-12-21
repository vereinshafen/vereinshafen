<?php

namespace Vereinshafen\Core\Module;

use RuntimeException;

/**
 * An archive that is no usable module. Nothing on the server changed (the staging folder is removed).
 * $reason is a translation key of the domain "core" under "module.upload.refused.*", $parameters its placeholders.
 */
final class ModuleUploadRefusedException extends RuntimeException
{
    /** @param array<string, string> $parameters */
    public function __construct(public readonly string $reason, public readonly array $parameters = [])
    {
        parent::__construct($reason);
    }
}
