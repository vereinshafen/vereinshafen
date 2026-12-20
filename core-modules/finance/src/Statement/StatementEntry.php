<?php

namespace Vereinshafen\Finance\Statement;

use Vereinshafen\Finance\Booking\Booking;

/** A booking counted in the chosen lines, with the part of its amount that lies in them. */
final readonly class StatementEntry
{
    public function __construct(public Booking $booking, public int $cents)
    {
    }
}
