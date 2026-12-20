<?php

namespace Vereinshafen\Core\Mail;

/** Asks the background work to send the outbox row with this id. */
final readonly class SendMail
{
    public function __construct(public int $id)
    {
    }
}
