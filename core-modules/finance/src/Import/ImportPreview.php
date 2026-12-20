<?php

namespace Vereinshafen\Finance\Import;

use Vereinshafen\Finance\Intake\IntakePreview;
use Vereinshafen\Finance\Intake\StatementBalance;

final readonly class ImportPreview
{
    /** @param list<UnreadableEntry> $unreadable */
    public function __construct(
        public string $token,
        public int $accountId,
        public string $fileName,
        public string $formatLabel,
        public string $formatDomain,
        public IntakePreview $intake,
        public array $unreadable,
        public ?StatementBalance $closing,
        public ?int $computedAfterCents,
    ) {
    }
}
