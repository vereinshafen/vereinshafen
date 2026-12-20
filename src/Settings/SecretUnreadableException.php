<?php

namespace Vereinshafen\Core\Settings;

use RuntimeException;

/** A stored secret cannot be opened: the APP_SECRET changed or the value is damaged. */
final class SecretUnreadableException extends RuntimeException
{
}
