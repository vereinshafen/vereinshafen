<?php

namespace Vereinshafen\Mail\Model;

use Symfony\Component\Translation\TranslatableMessage;

/** How a sending ended, with one sentence for the page. */
final readonly class MailResult
{
    public function __construct(
        public bool $sent,
        public TranslatableMessage $message,
        /** The technical reason of a failed sending, for the server command only; never shown on a page. */
        public ?string $reason = null
    ) {
    }
}
