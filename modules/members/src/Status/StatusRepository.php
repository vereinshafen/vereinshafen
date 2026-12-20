<?php

namespace Vereinshafen\Members\Status;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Vereinshafen\Members\Member\Member;

/** @extends ServiceEntityRepository<Status> */
final class StatusRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Status::class);
    }

    /** @return list<Status> by position, then name */
    public function ordered(): array
    {
        return $this->findBy([], ['position' => 'ASC', 'name' => 'ASC']);
    }

    public function nextPosition(): int
    {
        return (int) $this->createQueryBuilder('s')->select('MAX(s.position)')->getQuery()->getSingleScalarResult() + 1;
    }

    /** Whether another status has this name, ignoring case. */
    public function nameTaken(string $name, ?Status $except = null): bool
    {
        $query = $this->createQueryBuilder('s')
            ->select('COUNT(s.id)')
            ->where('LOWER(s.name) = :name')
            ->setParameter('name', mb_strtolower($name));
        if ($except?->getId() !== null) {
            $query->andWhere('s.id <> :id')->setParameter('id', $except->getId());
        }

        return (int) $query->getQuery()->getSingleScalarResult() > 0;
    }

    public function memberCount(Status $status): int
    {
        return (int) $this->getEntityManager()->createQueryBuilder()
            ->select('COUNT(m.id)')
            ->from(Member::class, 'm')
            ->where('m.status = :status')
            ->setParameter('status', $status)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
