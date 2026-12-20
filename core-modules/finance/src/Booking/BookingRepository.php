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
}
