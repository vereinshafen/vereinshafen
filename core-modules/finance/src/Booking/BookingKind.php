<?php

namespace Vereinshafen\Finance\Booking;

enum BookingKind: string
{
    case Regular = 'regular';
    case Transfer = 'transfer';
    case AreaTransfer = 'area_transfer';
}
