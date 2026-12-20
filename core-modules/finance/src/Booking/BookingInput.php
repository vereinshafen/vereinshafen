<?php

namespace Vereinshafen\Finance\Booking;

use DateTimeImmutable;

final readonly class BookingInput
{
    public function __construct(
        public int $accountId,
        public DateTimeImmutable $bookedOn,
        public int $amountCents,
        public string $counterparty,
        public string $purpose,
        public ?int $categoryId = null,
    ) {
    }
}
