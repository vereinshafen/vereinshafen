<?php

namespace Vereinshafen\Core\Listing;

final readonly class BulkResult
{
    /** @param array<string, int> $leftOut reason => count; the handler gives finished (translated) labels */
    public function __construct(public int $changed, public array $leftOut = [])
    {
    }
}
