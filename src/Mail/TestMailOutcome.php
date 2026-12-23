<?php

namespace Vereinshafen\Core\Mail;

/** What a page says about a test mail: a flash type ("success", "danger", "warning", "info") and the German message. */
final readonly class TestMailOutcome
{
    public function __construct(public string $type, public string $message)
    {
    }
}
