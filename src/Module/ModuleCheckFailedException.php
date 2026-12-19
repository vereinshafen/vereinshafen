<?php

namespace Vereinshafen\Core\Module;

use RuntimeException;

/** The process of a module check failed; the message says why, readable and without a stack trace. */
final class ModuleCheckFailedException extends RuntimeException
{
}
