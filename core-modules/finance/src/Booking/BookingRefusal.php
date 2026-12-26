<?php

namespace Vereinshafen\Finance\Booking;

enum BookingRefusal: string
{
    case Amount = 'amount';
    case BeforeOpening = 'before_opening';
    case AmountWhileSplit = 'amount_while_split';
    /** Account or amount of a paired transfer. */
    case PairedFixed = 'paired_fixed';
    /** No part, a part of 0, or another sum. */
    case PartsDiffer = 'parts_differ';
    case SameArea = 'same_area';
    /** Same account, other amount, itself, or an area transfer. */
    case PartnerMismatch = 'partner_mismatch';
    /** The partner is paired already. */
    case ChangedMeanwhile = 'changed_meanwhile';
    case AreaTransferFixed = 'area_transfer_fixed';
    case YearClosed = 'year_closed';
    /** The mark "no receipt needed" is for regular bookings only. */
    case NotRegular = 'not_regular';
    /** A mass change leaves out a booking with several parts. */
    case Split = 'split';
    /** A mass change leaves out a booking in an area without finance.book. */
    case NotBookable = 'not_bookable';
    /** A category that does not exist. */
    case UnknownCategory = 'unknown_category';
    /** An archived category the booking has not on a part already. */
    case CategoryArchived = 'category_archived';
    /** An archived area the booking has not on a part already. */
    case AreaArchived = 'area_archived';
}
