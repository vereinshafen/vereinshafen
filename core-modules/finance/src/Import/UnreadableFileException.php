<?php

namespace Vereinshafen\Finance\Import;

use RuntimeException;

final class UnreadableFileException extends RuntimeException
{
    /** @param array<string, mixed> $parameters */
    public function __construct(public readonly string $reason, public readonly array $parameters = [])
    {
        parent::__construct($reason);
    }
}
