<?php

namespace Vereinshafen\Members\SelfService;

/** The outcome of saving "Meine Daten". */
final readonly class SelfSaveResult
{
    /**
     * @param list<string> $changed      the changed field identifiers
     * @param string|null  $pendingEmail the new address a confirmation link was mailed to, if the member entered one
     */
    public function __construct(public array $changed, public ?string $pendingEmail)
    {
    }
}
