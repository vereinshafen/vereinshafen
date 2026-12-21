<?php

namespace Vereinshafen\Core\Module;

use RuntimeException;

/** Module work waits for a run request of the browser: the switch stops here and is repeated when the result is there. */
final class ModuleRunDue extends RuntimeException
{
    public function __construct(public readonly string $token)
    {
        parent::__construct('The module work waits for its run request.');
    }
}
