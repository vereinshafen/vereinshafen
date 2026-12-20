<?php

namespace Vereinshafen\Core\Mail;

use RuntimeException;

final class UnknownPlaceholderException extends RuntimeException
{
    /** @param list<string> $names */
    public function __construct(public readonly array $names)
    {
        parent::__construct(sprintf('Unknown placeholders: %s.', implode(', ', $names)));
    }
}
