<?php

namespace Vereinshafen\Core\Role;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Role> */
final class RoleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Role::class);
    }

    /** Whether another role has this name, ignoring case. */
    public function nameTaken(string $name, ?Role $except = null): bool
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
}
