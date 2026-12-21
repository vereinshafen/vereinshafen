<?php

namespace Vereinshafen\Core\Install;

use RuntimeException;

/** The database cannot be used; the message is safe to show (it never contains the password). */
class DatabaseAccessException extends RuntimeException
{
}
