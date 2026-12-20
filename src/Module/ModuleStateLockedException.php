<?php

namespace Vereinshafen\Core\Module;

use RuntimeException;

/** modules.json stayed locked by another process for the time given. */
final class ModuleStateLockedException extends RuntimeException
{
}
