<?php

namespace Vereinshafen\Core\Role;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Core\Access\AreaSelection;
use Vereinshafen\Core\Access\RightRegistry;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Area\AreaRepository;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Security\PrincipalInterface;

/** Grants and revokes roles for principal keys (ROLE-06); in phase 16 only the administrator may. */
#[Autoconfigure(public: true)]
final class RoleGranting
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly RightRegistry $registry,
        private readonly AreaRepository $areas,
    ) {
    }

    /** @return list<GrantOption> roles the actor may grant, by name */
    public function grantable(PrincipalInterface $actor): array
    {
        if (!$actor instanceof Admin) {
            return [];
        }
        $options = [];
        foreach ($this->roles() as $role) {
            $options[] = new GrantOption($role, AreaSelection::all(), $this->needsArea($role));
        }

        return $options;
    }

    /** @throws RoleGrantRefusedException */
    public function grant(PrincipalInterface $actor, string $principalKey, int $roleId, ?int $areaId): RoleGrant
    {
        $role = null;
        $needsArea = false;
        foreach ($this->grantable($actor) as $option) {
            if ($option->role->getId() === $roleId) {
                $role = $option->role;
                $needsArea = $option->needsArea;
            }
        }
        if ($role === null) {
            throw new RoleGrantRefusedException(RoleGrantRefusedException::NOT_ALLOWED);
        }

        $area = null;
        if ($areaId !== null) {
            if (!$needsArea) {
                throw new RoleGrantRefusedException(RoleGrantRefusedException::AREA_NOT_ALLOWED);
            }
            $area = $this->areas->find($areaId);
            if (!$area instanceof Area || $area->isArchived()) {
                throw new RoleGrantRefusedException(RoleGrantRefusedException::AREA_UNKNOWN);
            }
        }

        $query = $this->entityManager->createQueryBuilder()
            ->select('COUNT(g.id)')
            ->from(RoleGrant::class, 'g')
            ->where('g.role = :role AND g.principalKey = :key')
            ->setParameter('role', $role)
            ->setParameter('key', $principalKey);
        if ($area === null) {
            $query->andWhere('g.area IS NULL');
        } else {
            $query->andWhere('g.area = :area')->setParameter('area', $area);
        }
        if ((int) $query->getQuery()->getSingleScalarResult() > 0) {
            throw new RoleGrantRefusedException(RoleGrantRefusedException::DUPLICATE);
        }

        $grant = new RoleGrant($role, $principalKey, $area);
        $this->entityManager->persist($grant);
        $this->entityManager->flush();

        return $grant;
    }

    /** @throws RoleGrantRefusedException */
    public function revoke(PrincipalInterface $actor, int $grantId): void
    {
        if (!$actor instanceof Admin) {
            throw new RoleGrantRefusedException(RoleGrantRefusedException::NOT_ALLOWED);
        }
        $grant = $this->entityManager->find(RoleGrant::class, $grantId);
        if (!$grant instanceof RoleGrant) {
            throw new RoleGrantRefusedException(RoleGrantRefusedException::UNKNOWN_GRANT);
        }
        $this->entityManager->remove($grant);
        $this->entityManager->flush();
    }

    /** @return list<RoleGrant> by role name, then area name (null = everywhere first) */
    public function grantsOf(string $principalKey): array
    {
        $grants = $this->entityManager->createQueryBuilder()
            ->select('g', 'r', 'a')
            ->from(RoleGrant::class, 'g')
            ->join('g.role', 'r')
            ->leftJoin('g.area', 'a')
            ->where('g.principalKey = :key')
            ->setParameter('key', $principalKey)
            ->getQuery()
            ->getResult();
        $grants = array_values(array_filter($grants, static fn(mixed $g): bool => $g instanceof RoleGrant));
        usort($grants, static fn(RoleGrant $a, RoleGrant $b): int => [$a->getRole()->getName(), $a->getArea()?->getName() ?? ''] <=> [$b->getRole()->getName(), $b->getArea()?->getName() ?? '']);

        return $grants;
    }

    /** Deletes all grants of a key that no longer exists. */
    public function forget(string $principalKey): void
    {
        $this->entityManager->createQueryBuilder()
            ->delete(RoleGrant::class, 'g')
            ->where('g.principalKey = :key')
            ->setParameter('key', $principalKey)
            ->getQuery()
            ->execute();
    }

    /** @return list<Role> */
    private function roles(): array
    {
        return $this->entityManager->getRepository(Role::class)->findBy([], ['name' => 'ASC']);
    }

    private function needsArea(Role $role): bool
    {
        foreach ($role->rightKeys() as $key) {
            if ($this->registry->get($key)?->areaScoped === true) {
                return true;
            }
        }

        return false;
    }
}
