<?php

namespace Vereinshafen\Core\Backup;

use RuntimeException;

/** The restore would damage data: nothing was changed. */
final class RestoreRefusedException extends RuntimeException
{
}
