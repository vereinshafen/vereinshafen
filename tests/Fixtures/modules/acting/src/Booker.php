<?php

namespace Vereinshafen\Fixture\Acting;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Booking\BookingInput;
use Vereinshafen\Finance\Booking\BookingService;

/** Books one euro on the oldest account through the booking service; the purpose says who started it. */
final readonly class Booker
{
    public function __construct(private BookingService $bookings, private EntityManagerInterface $entityManager)
    {
    }

    /** @return Booking|null null when there is no account to book on */
    public function book(string $purpose): ?Booking
    {
        $account = $this->entityManager->getRepository(Account::class)->findOneBy([], ['id' => 'ASC']);
        if ($account === null) {
            return null;
        }

        return $this->bookings->create(new BookingInput((int) $account->getId(), new DateTimeImmutable('today'), 100, '', $purpose));
    }
}
