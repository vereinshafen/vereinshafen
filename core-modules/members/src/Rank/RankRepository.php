<?php

namespace Vereinshafen\Members\Rank;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Vereinshafen\Members\Member\Member;

/** @extends ServiceEntityRepository<Rank> */
final class RankRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Rank::class);
    }

    /** @return list<Rank> by name */
    public function ordered(): array
    {
        return $this->findBy([], ['name' => 'ASC']);
    }

    /** Whether another rank has this name, ignoring case. */
    public function nameTaken(string $name, ?Rank $except = null): bool
    {
        $query = $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('LOWER(r.name) = :name')
            ->setParameter('name', mb_strtolower($name));
        if ($except?->getId() !== null) {
            $query->andWhere('r.id <> :id')->setParameter('id', $except->getId());
        }

        return (int) $query->getQuery()->getSingleScalarResult() > 0;
    }

    public function memberCount(Rank $rank): int
    {
        return (int) $this->getEntityManager()->createQueryBuilder()
            ->select('COUNT(m.id)')
            ->from(Member::class, 'm')
            ->where('m.rank = :rank')
            ->setParameter('rank', $rank)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
