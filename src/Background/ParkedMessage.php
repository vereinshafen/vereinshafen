<?php

namespace Vereinshafen\Core\Background;

/** A message whose class is not there (its module is gone); written back unchanged. */
final readonly class ParkedMessage
{
    /** @param array<string, string> $headers */
    public function __construct(public string $body, public array $headers)
    {
    }
}
