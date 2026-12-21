<?php

namespace Vereinshafen\Core\Backup;

use RuntimeException;

/** The archive is not one the writer wrote, or holds an entry that must not be restored. */
final class UnsafeArchiveException extends RuntimeException
{
}
