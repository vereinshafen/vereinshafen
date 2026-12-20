<?php

namespace Vereinshafen\Finance\Log;

use DateTimeImmutable;

/** One changed field of one log entry, ready to show. */
final readonly class LogRow
{
    public function __construct(
        public DateTimeImmutable $at,
        public string $who,
        public string $field,
        public string $before,
        public string $after,
    ) {
    }
}
