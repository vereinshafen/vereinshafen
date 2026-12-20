<?php

namespace Vereinshafen\Finance\Import;

use Vereinshafen\Finance\Intake\IncomingBooking;
use Vereinshafen\Finance\Intake\StatementBalance;

/** The merged result of one upload (one file or all files of a ZIP). */
final readonly class StatementReading
{
    /**
     * @param list<IncomingBooking> $bookings
     * @param list<UnreadableEntry> $unreadable
     */
    public function __construct(public string $source, public string $formatLabel, public string $formatDomain, public ?string $accountIdentifier, public array $bookings, public array $unreadable, public ?StatementBalance $closing)
    {
    }
}
