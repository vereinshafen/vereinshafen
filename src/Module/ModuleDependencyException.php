<?php

namespace Vereinshafen\Core\Module;

use RuntimeException;

/** A module cannot be switched because of the modules it requires or that require it; the message names them. */
final class ModuleDependencyException extends RuntimeException
{
}
