<?php

namespace Vereinshafen\Core\Mail;

use Symfony\Component\Messenger\Attribute\AsMessage;

/** Asks the background work to send the outbox row with this id. */
#[AsMessage('async')]
final readonly class SendMail
{
    public function __construct(public int $id)
    {
    }
}
