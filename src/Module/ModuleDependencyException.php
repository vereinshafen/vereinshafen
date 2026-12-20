<?php

namespace Vereinshafen\Core\Module;

use RuntimeException;

/**
 * A module cannot be switched because of the modules it requires or that require it; the message names them.
 * $names are the modules to switch on first (switching on) or to switch off first (switching off).
 * With $takeOverFirst they are modules with a changed folder that wait to be taken over or repaired first.
 */
final class ModuleDependencyException extends RuntimeException
{
    /** @param list<string> $names */
    public function __construct(string $message, public readonly array $names = [], public readonly bool $takeOverFirst = false)
    {
        parent::__construct($message);
    }
}
