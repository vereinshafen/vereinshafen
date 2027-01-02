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

    /** @return list<Role> the roles granted to the user, by name */
    public function rolesOf(User $user): array
    {
        return $this->getEntityManager()->createQueryBuilder()
            ->select('role')
            ->from(Role::class, 'role')
            ->join(RoleGrant::class, 'grant', 'WITH', 'grant.role = role')
            ->where('grant.user = :user')
            ->orderBy('role.name')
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

    /**
     * The user then holds exactly these roles: grants of others are removed, missing ones persisted; flushes.
     *
     * @param list<Role> $roles
     */
    public function replace(User $user, array $roles): void
    {
        $entityManager = $this->getEntityManager();
        $missing = $roles;
        foreach ($this->findBy(['user' => $user]) as $grant) {
            $position = array_search($grant->getRole(), $missing, true);
            if ($position === false) {
                $entityManager->remove($grant);
            } else {
                unset($missing[$position]);
            }
        }
        foreach ($missing as $role) {
            $entityManager->persist(new RoleGrant($user, $role));
        }
        $entityManager->flush();
    }
}
