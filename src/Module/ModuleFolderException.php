<?php

namespace Vereinshafen\Core\Module;

use RuntimeException;

/** A folder is not a usable module package; the message says why. */
final class ModuleFolderException extends RuntimeException
{
}
