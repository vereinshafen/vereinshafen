<?php

namespace Vereinshafen\Core\Mail;

/** A template with the text in use (the edited one, or the one that came with its owner). */
final readonly class MailTemplate
{
    /** @param list<string> $placeholders */
    public function __construct(public string $key, public string $domain, public string $labelKey, public string $subject, public string $body, public array $placeholders, public bool $edited)
    {
    }
}
