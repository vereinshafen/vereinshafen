<?php

namespace Vereinshafen\Core\Mail;

/** Dispatched when a mail was queued again, sent or failed. */
final readonly class MailStateChanged
{
    public function __construct(public int $id, public ?string $reference, public MailState $state)
    {
    }
}
