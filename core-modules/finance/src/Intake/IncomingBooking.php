<?php

namespace Vereinshafen\Finance\Intake;

use DateTimeImmutable;

/** One booking as a source delivers it. Empty $parts means one part with the full amount. */
final readonly class IncomingBooking
{
    /** @param list<IncomingPart> $parts must add up to $amountCents when not empty */
    public function __construct(
        public string $externalId,
        public DateTimeImmutable $bookedOn,
        public ?DateTimeImmutable $valueOn,
        public int $amountCents,
        public string $counterparty,
        public string $counterpartyAccount,
        public string $purpose,
        public array $parts = [],
    ) {
    }
}
