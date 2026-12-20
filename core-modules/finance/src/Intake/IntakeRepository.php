<?php

namespace Vereinshafen\Finance\Intake;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;
use Vereinshafen\Finance\Booking\Booking;

/** @extends ServiceEntityRepository<Intake> */
final class IntakeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Intake::class);
    }

    /**
     * The newest import of the accounts.
     *
     * @param list<int> $accountIds
     */
    public function latest(array $accountIds): ?Intake
    {
        if ($accountIds === []) {
            return null;
        }

        /* @var ?Intake */
        return $this->createQueryBuilder('i')
            ->where('IDENTITY(i.account) IN (:accounts)')->setParameter('accounts', $accountIds)
            ->orderBy('i.createdAt', 'DESC')->addOrderBy('i.id', 'DESC')
            ->setMaxResults(1)->getQuery()->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
    }

    public function newBookings(int $intakeId): int
    {
        return (int) $this->getEntityManager()->createQueryBuilder()
            ->select('COUNT(b.id)')->from(Booking::class, 'b')
            ->where('IDENTITY(b.intake) = :intake')->setParameter('intake', $intakeId)
            ->getQuery()->getSingleScalarResult();
    }

    /**
     * The time of the newest import per account; accounts without one are missing.
     *
     * @param list<int> $accountIds
     *
     * @return array<int, DateTimeImmutable>
     */
    public function lastImports(array $accountIds): array
    {
        if ($accountIds === []) {
            return [];
        }

        /** @var list<array{account: int|string, last: string}> $rows */
        $rows = $this->createQueryBuilder('i')
            ->select('IDENTITY(i.account) AS account', 'MAX(i.createdAt) AS last')
            ->where('IDENTITY(i.account) IN (:accounts)')->setParameter('accounts', $accountIds)
            ->groupBy('i.account')->getQuery()->getArrayResult();

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row['account']] = new DateTimeImmutable($row['last'], new DateTimeZone('UTC'));
        }

        return $result;
    }
}
