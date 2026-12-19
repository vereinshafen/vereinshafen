<?php

namespace Vereinshafen\Core\Role;

use InvalidArgumentException;

/** A right key was given that no module registers. */
final class UnknownRight extends InvalidArgumentException
{
}
