<?php

namespace Vereinshafen\Core\Mail;

use RuntimeException;

final class MailTemplateNotFoundException extends RuntimeException
{
    public function __construct(public readonly string $key)
    {
        parent::__construct(sprintf('There is no mail template "%s".', $key));
    }
}
