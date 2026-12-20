<?php

namespace Vereinshafen\Finance\Intake;

final readonly class IntakePreview
{
    /**
     * @param list<IncomingBooking> $new
     * @param list<IncomingBooking> $known   already stored for the account, or repeated within this input
     * @param list<InvalidBooking>  $invalid
     */
    public function __construct(public array $new, public array $known, public array $invalid)
    {
    }
}
