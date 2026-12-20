<?php

namespace Vereinshafen\Core\Module;

use RuntimeException;

/**
 * A module cannot be switched because of the modules it requires or that require it; the message names them.
 * $names are the modules to switch on first (switching on) or to switch off first (switching off).
 */
final class ModuleDependencyException extends RuntimeException
{
    /** @param list<string> $names */
    public function __construct(string $message, public readonly array $names = [])
    {
        parent::__construct($message);
    }
}
