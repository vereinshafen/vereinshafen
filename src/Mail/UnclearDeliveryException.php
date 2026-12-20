<?php

namespace Vereinshafen\Core\Mail;

use Symfony\Component\Mailer\Exception\TransportException;

/** The connection broke after the end of the data was written: the server may have taken the mail. */
final class UnclearDeliveryException extends TransportException
{
}
