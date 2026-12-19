<?php

namespace Vereinshafen\Core\Security;

use RuntimeException;

/** The password of the administrator was to be reset before the setup created the administrator. */
final class NoAdministratorException extends RuntimeException
{
}
