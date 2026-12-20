<?php

namespace Vereinshafen\Finance\Booking;

/** Signed like the booking. */
final readonly class PartInput
{
    public function __construct(
        public int $areaId,
        public ?int $categoryId,
        public int $amountCents,
    ) {
    }
}
