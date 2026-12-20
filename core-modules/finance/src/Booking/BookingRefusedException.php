<?php

namespace Vereinshafen\Finance\Booking;

use DomainException;

final class BookingRefusedException extends DomainException
{
    public function __construct(public readonly BookingRefusal $reason)
    {
        parent::__construct('Booking refused: ' . $reason->value);
    }

    /** In the translation domain finance. */
    public function translationKey(): string
    {
        return 'booking.refused.' . $this->reason->value;
    }
}
