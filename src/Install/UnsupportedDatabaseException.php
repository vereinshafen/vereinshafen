<?php

namespace Vereinshafen\Core\Install;

/** The server is a MySQL or a MariaDB older than 11.8. */
final class UnsupportedDatabaseException extends DatabaseAccessException
{
}
