<?php

namespace Vereinshafen\Core\Module;

use RuntimeException;

/** Refused: the module is switched on, paused or being taken over. */
final class ModuleRunningException extends RuntimeException
{
    public function __construct(public readonly string $name)
    {
        parent::__construct(sprintf('"%s" is switched on; switch it off first.', $name));
    }
}
