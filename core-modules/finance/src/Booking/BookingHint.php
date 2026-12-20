<?php

namespace Vereinshafen\Finance\Booking;

/** What is missing on a regular booking. */
enum BookingHint: string
{
    case NoCategory = 'no_category';
    case NoReceipt = 'no_receipt';
}
