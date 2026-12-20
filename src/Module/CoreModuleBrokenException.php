<?php

namespace Vereinshafen\Core\Module;

use RuntimeException;

/** A core module cannot run; the message names it and the reason. Stops the update. */
final class CoreModuleBrokenException extends RuntimeException
{
}
