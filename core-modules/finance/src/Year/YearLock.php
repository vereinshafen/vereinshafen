<?php

namespace Vereinshafen\Finance\Year;

use DateTimeImmutable;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Vereinshafen\Finance\Booking\BookingRefusal;
use Vereinshafen\Finance\Booking\BookingRefusedException;

/** The protection of closed years for writers; only inside their transaction (E93, E94). */
final class YearLock
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * Takes the guard row shared; the first statement of the transaction.
     *
     * @throws LogicException when the row is missing
     */
    public function shared(): void
    {
        $this->guard(LockMode::PESSIMISTIC_READ);
    }

    /** Takes the guard row exclusively, for a closing. */
    public function exclusive(): void
    {
        $this->guard(LockMode::PESSIMISTIC_WRITE);
    }

    /**
     * Locking read, after the bookings are locked.
     *
     * @throws BookingRefusedException YearClosed
     */
    public function assertOpen(DateTimeImmutable ...$days): void
    {
        if ($this->closedAmong(...$days) !== []) {
            throw new BookingRefusedException(BookingRefusal::YearClosed);
        }
    }

    /**
     * Locking read like assertOpen, without refusing.
     *
     * @return list<int> the closed years among those of the days
     */
    public function closedAmong(DateTimeImmutable ...$days): array
    {
        $years = array_values(array_unique(array_map(static fn(DateTimeImmutable $day): int => (int) $day->format('Y'), $days)));
        if ($years === []) {
            return [];
        }
        /** @var list<int> $closed */
        $closed = $this->entityManager
            ->createQuery('SELECT c.year FROM ' . ClosedYear::class . ' c WHERE c.year IN (:years) ORDER BY c.year')
            ->setParameter('years', $years)
            ->setLockMode(LockMode::PESSIMISTIC_READ)
            ->getSingleColumnResult();

        return $closed;
    }

    /** @param LockMode::PESSIMISTIC_* $mode */
    private function guard(LockMode $mode): void
    {
        $ids = $this->entityManager
            ->createQuery('SELECT g.id FROM ' . YearGuard::class . ' g WHERE g.id = 1')
            ->setLockMode($mode)
            ->getSingleColumnResult();
        if ($ids === []) {
            throw new LogicException('The row of finance__year_guard is missing.');
        }
    }
}
