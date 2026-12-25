<?php

namespace Vereinshafen\Fixture\Acting;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Finance\Booking\BookingRefusedException;

/** The public page /acting/book: it checks nothing itself and leaves the decision to the booking service. */
final readonly class BookController
{
    public const string PURPOSE = 'page';

    public function __construct(private Booker $booker)
    {
    }

    #[Route('/book', name: 'acting_book', methods: ['POST'], options: ['public' => true])]
    public function book(): Response
    {
        try {
            $booking = $this->booker->book(self::PURPOSE);
        } catch (BookingRefusedException|AccessDeniedException) {
            return new Response('refused', Response::HTTP_FORBIDDEN);
        }

        return $booking === null ? new Response('no account', Response::HTTP_CONFLICT) : new Response('booked ' . $booking->getId());
    }
}
