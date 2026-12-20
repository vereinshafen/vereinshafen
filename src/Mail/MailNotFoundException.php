<?php

namespace Vereinshafen\Core\Mail;

use RuntimeException;

final class MailNotFoundException extends RuntimeException
{
    public function __construct(public readonly int $id)
    {
        parent::__construct(sprintf('There is no mail %d.', $id));
    }
}
