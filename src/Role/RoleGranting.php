<?php

namespace Vereinshafen\Core\Role;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Access\AreaSelection;
use Vereinshafen\Core\Access\RightRegistry;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Area\AreaRepository;
use Vereinshafen\Core\Security\PrincipalInterface;

/** Grants and revokes roles for principal keys (ROLE-06); the administrator and holders of core.roles.grant within their selection. */
#[Autoconfigure(public: true)]
final class RoleGranting
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly RightRegistry $registry,
        private readonly AreaRepository $areas,
        private readonly Actor $actor,
    ) {
    }

    /** @return list<GrantOption> roles the actor may grant, by name */
    public function grantable(PrincipalInterface $actor): array
    {
        $roles = $this->roles();
        if ($actor->isAdministrator()) {
            return array_map(fn(Role $role): GrantOption => new GrantOption($role, AreaSelection::all(), $this->needsArea($role)), $roles);
        }

        $grants = $this->entityManager->createQueryBuilder()
            ->select('g')
            ->from(RoleGrant::class, 'g')
            ->join('g.role', 'r')
            ->join('r.rights', 'rr')
            ->where('g.principalKey = :key AND rr.rightKey = :right')
            ->setParameter('key', $actor->key())
            ->setParameter('right', 'core.roles.grant')
            ->getQuery()
            ->getResult();
        // role id => null (everywhere) or list of area ids
        $named = [];
        foreach ($grants as $grant) {
            if (!$grant instanceof RoleGrant) {
                continue;
            }
            $holder = $grant->getRole();
            $ids = $holder->grantsAll() ? array_map(static fn(Role $r): int => (int) $r->getId(), $roles) : array_map(static fn(Role $r): int => (int) $r->getId(), $holder->grantableRoles());
            $areaId = $grant->getArea()?->getId();
            foreach ($ids as $id) {
                if ($areaId === null) {
                    $named[$id] = null;
                } elseif (!array_key_exists($id, $named)) {
                    $named[$id] = [$areaId];
                } elseif ($named[$id] !== null) {
                    $named[$id][] = $areaId;
                }
            }
        }

        $options = [];
        foreach ($roles as $role) {
            $id = (int) $role->getId();
            if (!array_key_exists($id, $named)) {
                continue;
            }
            $areas = $named[$id] === null ? AreaSelection::all() : AreaSelection::only($named[$id]);
            $needsArea = $this->needsArea($role);
            if (!$areas->isAll() && (!$needsArea || $this->hasUnscopedRight($role))) {
                continue;
            }
            $options[] = new GrantOption($role, $areas, $needsArea);
        }

        return $options;
    }

    /** @throws AccessDeniedException|RoleGrantRefusedException */
    public function grant(string $principalKey, int $roleId, ?int $areaId): RoleGrant
    {
        $actor = $this->actor->principal() ?? throw new AccessDeniedException('Nobody is logged in.');
        $role = null;
        $needsArea = false;
        $areas = AreaSelection::all();
        foreach ($this->grantable($actor) as $option) {
            if ($option->role->getId() === $roleId) {
                $role = $option->role;
                $needsArea = $option->needsArea;
                $areas = $option->areas;
            }
        }
        if ($role === null || (!$areas->isAll() && ($areaId === null || !$areas->contains($areaId)))) {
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

    /** @throws AccessDeniedException|RoleGrantRefusedException */
    public function revoke(int $grantId): void
    {
        $actor = $this->actor->principal() ?? throw new AccessDeniedException('Nobody is logged in.');
        $grant = $this->entityManager->find(RoleGrant::class, $grantId);
        if (!$grant instanceof RoleGrant) {
            throw new RoleGrantRefusedException(RoleGrantRefusedException::UNKNOWN_GRANT);
        }
        if (!$this->mayRevoke($actor, $grant)) {
            throw new RoleGrantRefusedException(RoleGrantRefusedException::NOT_ALLOWED);
        }
        $this->entityManager->remove($grant);
        $this->entityManager->flush();
    }

    /** The grant's role is grantable by the actor and its area (null = everywhere) lies within the option's areas. */
    public function mayRevoke(PrincipalInterface $actor, RoleGrant $grant): bool
    {
        foreach ($this->grantable($actor) as $option) {
            if ($option->role->getId() === $grant->getRole()->getId()) {
                $areaId = $grant->getArea()?->getId();

                return $option->areas->isAll() || ($areaId !== null && $option->areas->contains($areaId));
            }
        }

        return false;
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

    /**
     * Deletes all grants of a key that no longer exists.
     *
     * @throws AccessDeniedException unless the system acts
     */
    public function forget(string $principalKey): void
    {
        $this->actor->requireSystem();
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

    private function hasUnscopedRight(Role $role): bool
    {
        foreach ($role->rightKeys() as $key) {
            if ($this->registry->get($key)?->areaScoped !== true) {
                return true;
            }
        }

        return false;
    }
}
