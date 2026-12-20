<?php

namespace Vereinshafen\Core\Module;

use RuntimeException;

/** A core module is not switched. */
final class CoreModuleSwitchException extends RuntimeException
{
    public function __construct(public readonly string $name)
    {
        parent::__construct(sprintf('"%s" belongs to the application and is always on.', $name));
    }
}
