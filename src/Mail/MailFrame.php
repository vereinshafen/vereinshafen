<?php

namespace Vereinshafen\Core\Mail;

/** The texts around the content of a mail, as HTML. */
final readonly class MailFrame
{
    public function __construct(public string $head, public string $foot)
    {
    }

    public function isEmpty(): bool
    {
        return trim($this->head) === '' && trim($this->foot) === '';
    }
}
