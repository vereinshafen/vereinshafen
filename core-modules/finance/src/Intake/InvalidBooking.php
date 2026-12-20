<?php

namespace Vereinshafen\Finance\Intake;

final readonly class InvalidBooking
{
    public function __construct(public IncomingBooking $booking, public IntakeReason $reason)
    {
    }
}
