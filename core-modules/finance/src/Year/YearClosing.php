<?php

namespace Vereinshafen\Finance\Year;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Core\Security\PrincipalInterface;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Booking\Booking;

#[Autoconfigure(public: true)]
final class YearClosing
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly YearLock $lock,
        private readonly Security $security,
    ) {
    }

    /**
     * From the earliest opening date or booking to last year, newest first; [] without an account and a booking.
     *
     * @return list<YearRow>
     */
    public function years(): array
    {
        $first = $this->entityManager
            ->createQuery('SELECT MIN(a.openingDate) FROM ' . Account::class . ' a')
            ->getSingleScalarResult();
        $firstBooking = $this->entityManager
            ->createQuery('SELECT MIN(b.bookedOn) FROM ' . Booking::class . ' b')
            ->getSingleScalarResult();
        $starts = array_map(static fn(mixed $day): int => (int) substr((string) $day, 0, 4), array_filter([$first, $firstBooking]));
        if ($starts === []) {
            return [];
        }

        $closed = [];
        foreach ($this->entityManager->getRepository(ClosedYear::class)->findAll() as $year) {
            $closed[$year->getYear()] = $year;
        }
        $rows = [];
        for ($year = $this->currentYear() - 1; $year >= min($starts); --$year) {
            $rows[] = new YearRow($year, ($closed[$year] ?? null)?->getClosedAt(), ($closed[$year] ?? null)?->getClosedBy());
        }

        return $rows;
    }

    /** Plain read for pages; never the protection of a write. */
    public function isClosed(DateTimeImmutable $day): bool
    {
        return $this->entityManager->find(ClosedYear::class, (int) $day->format('Y')) !== null;
    }

    /**
     * By the account logged in.
     *
     * @throws YearRefusedException
     */
    public function close(int $year): void
    {
        if ($year >= $this->currentYear()) {
            throw new YearRefusedException(YearRefusal::NotOver);
        }
        $user = $this->security->getUser();
        if (!$user instanceof PrincipalInterface) {
            throw new LogicException('Nobody is logged in.');
        }

        $this->entityManager->wrapInTransaction(function () use ($year, $user): void {
            $this->lock->exclusive();
            if ($this->entityManager->find(ClosedYear::class, $year) !== null) {
                throw new YearRefusedException(YearRefusal::AlreadyClosed);
            }
            $this->entityManager->persist(new ClosedYear($year, $user->key()));
        });
    }

    private function currentYear(): int
    {
        return (int) (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y');
    }
}
