<?php

namespace Vereinshafen\Finance\Booking;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Booking> */
final class BookingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Booking::class);
    }

    /**
     * The locking query of E82, without a join: the first statement of a transaction.
     *
     * @param list<int> $ids
     *
     * @return array<int, Booking> by id
     */
    public function lock(array $ids): array
    {
        /* @var array<int, Booking> */
        return $this->getEntityManager()
            ->createQuery('SELECT b FROM ' . Booking::class . ' b INDEX BY b.id WHERE b.id IN (:ids) ORDER BY b.id')
            ->setParameter('ids', $ids)
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();
    }

    /**
     * @param list<string> $ids
     *
     * @return list<string> those of $ids the account already has
     */
    public function externalIdsOf(int $accountId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        /** @var list<string> $found */
        $found = $this->createQueryBuilder('b')
            ->select('b.externalId')
            ->where('b.account = :account AND b.externalId IN (:ids)')
            ->setParameter('account', $accountId)
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getSingleColumnResult();

        return $found;
    }

    /**
     * Possible other sides, nearest date first, ties by id.
     *
     * @return list<Booking>
     */
    public function transferCandidates(Booking $booking): array
    {
        /** @var list<Booking> $found */
        $found = $this->createQueryBuilder('b')
            ->where('b.kind IN (:kinds)')
            ->andWhere('b.account IS NOT NULL AND b.account <> :account')
            ->andWhere('b.amountCents = :amount')
            ->andWhere('b.partner IS NULL')
            ->setParameter('kinds', [BookingKind::Regular, BookingKind::Transfer])
            ->setParameter('account', $booking->getAccount())
            ->setParameter('amount', -$booking->getAmountCents())
            ->getQuery()
            ->getResult();
        $day = $booking->getBookedOn()->getTimestamp();
        usort($found, static fn(Booking $a, Booking $b): int => [abs($a->getBookedOn()->getTimestamp() - $day), $a->getId()] <=> [abs($b->getBookedOn()->getTimestamp() - $day), $b->getId()]);

        return $found;
    }
}
