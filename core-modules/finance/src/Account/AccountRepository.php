<?php

namespace Vereinshafen\Finance\Account;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Vereinshafen\Core\Access\AreaSelection;

/** @extends ServiceEntityRepository<Account> */
final class AccountRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Account::class);
    }

    /**
     * By name.
     *
     * @return list<Account>
     */
    public function inAreas(AreaSelection $areas): array
    {
        $query = $this->createQueryBuilder('a')->orderBy('a.name');
        if (!$areas->isAll()) {
            $query->where('IDENTITY(a.area) IN (:areas)')->setParameter('areas', $areas->ids());
        }

        /* @var list<Account> */
        return $query->getQuery()->getResult();
    }

    /** Ignoring case. */
    public function nameTaken(string $name, ?Account $except = null): bool
    {
        $query = $this->createQueryBuilder('a')
            ->select('COUNT(a.id)')
            ->where('LOWER(a.name) = :name')
            ->setParameter('name', mb_strtolower($name));
        if ($except?->getId() !== null) {
            $query->andWhere('a.id <> :id')->setParameter('id', $except->getId());
        }

        return (int) $query->getQuery()->getSingleScalarResult() > 0;
    }
}
