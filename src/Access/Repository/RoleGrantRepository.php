<?php

namespace Vereinshafen\Access\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Vereinshafen\Access\Entity\Role;
use Vereinshafen\Access\Entity\RoleGrant;
use Vereinshafen\User\Entity\User;

/**
 * @extends ServiceEntityRepository<RoleGrant>
 */
final class RoleGrantRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RoleGrant::class);
    }

    /** @return list<RoleGrant> with role and area fetched; by role name, everywhere first, then by area name */
    public function grantsOf(User $user): array
    {
        return $this->createQueryBuilder('grant')
            ->addSelect('role', 'area', "COALESCE(area.name, '') AS HIDDEN areaName")
            ->join('grant.role', 'role')
            ->leftJoin('grant.area', 'area')
            ->where('grant.user = :user')
            ->orderBy('role.name')
            ->addOrderBy('areaName')
            ->setParameter('user', $user)
            ->getQuery()
            ->getResult();
    }

    /** The number of distinct users holding the role. */
    public function holderCount(Role $role): int
    {
        return (int) $this->createQueryBuilder('grant')
            ->select('COUNT(DISTINCT grant.user)')
            ->where('grant.role = :role')
            ->setParameter('role', $role)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
