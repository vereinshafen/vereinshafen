<?php

namespace Vereinshafen\Core\Validation;

/** One refusal of a field, as a translation key (the validator's message template, or a key of the domain core). */
final readonly class RefusedMessage
{
    /** @param array<string, mixed> $parameters including '%count%' when the validator gave a plural */
    public function __construct(public string $key, public array $parameters = [], public string $domain = 'validators')
    {
    }
}
