<?php

namespace Vereinshafen\Finance\Import;

use Vereinshafen\Finance\Intake\IncomingBooking;
use Vereinshafen\Finance\Intake\StatementBalance;

final readonly class ParsedStatement
{
    /**
     * @param list<IncomingBooking> $bookings
     * @param list<UnreadableEntry> $unreadable
     */
    public function __construct(public ?string $accountIdentifier, public array $bookings, public array $unreadable, public ?StatementBalance $closing)
    {
    }
}
