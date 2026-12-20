<?php

namespace Vereinshafen\Finance\Booking;

use Vereinshafen\Finance\FinanceAccess;
use Vereinshafen\Finance\Year\YearClosing;

/** What show.html.twig needs, for the controllers that render it. */
final class BookingPage
{
    public function __construct(
        private readonly FinanceAccess $access,
        private readonly YearClosing $years,
    ) {
    }

    /** @return array{booking: Booking, amount: int, closed: bool, may_edit: bool} */
    public function parameters(Booking $booking): array
    {
        $amount = $booking->getAmountCents();
        if ($booking->getKind() === BookingKind::AreaTransfer) {
            $amount = max([0, ...array_map(static fn(BookingPart $part): int => $part->getAmountCents(), $booking->getParts())]);
        }
        $closed = $this->years->isClosed($booking->getBookedOn());

        return [
            'booking' => $booking,
            'amount' => $amount,
            'closed' => $closed,
            'may_edit' => !$closed && $booking->getKind() !== BookingKind::AreaTransfer && $this->access->mayBook($booking),
        ];
    }
}
