<?php

namespace Vereinshafen\Core\Mail;

use RuntimeException;

/** The chosen logo is no PNG or JPEG image, or too large. */
final class InvalidLogoException extends RuntimeException
{
}
