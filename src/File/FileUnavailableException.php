<?php

namespace Vereinshafen\Core\File;

use RuntimeException;

/** A stored file is unknown, missing, unreadable or changed. */
final class FileUnavailableException extends RuntimeException
{
}
