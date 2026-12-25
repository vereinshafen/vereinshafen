<?php

namespace Vereinshafen\Core\Role;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Access\RightRegistry;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Validation\InvalidNameException;

#[Autoconfigure(public: true)]
final class RoleService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly RoleRepository $roles,
        private readonly RightRegistry $registry,
        private readonly Actor $actor,
    ) {
    }

    /**
     * The selection is stored only with the right to grant roles, otherwise it is cleared.
     *
     * @param list<string> $rightKeys        registered keys only
     * @param list<int>    $grantableRoleIds
     *
     * @throws InvalidNameException|UnknownRightException
     */
    public function create(string $name, array $rightKeys, bool $grantsAll = false, array $grantableRoleIds = [], bool $secondFactorRequired = false): Role
    {
        $this->actor->require('core.roles.manage');
        $name = $this->validName($name);
        $this->checkRights($rightKeys);

        $role = new Role($name);
        $role->setSecondFactorRequired($secondFactorRequired);
        foreach ($rightKeys as $key) {
            $role->addRightKey($key);
        }
        $this->applyGrantable($role, $rightKeys, $grantsAll, $grantableRoleIds);
        $this->entityManager->persist($role);
        $this->entityManager->flush();

        return $role;
    }

    /**
     * Creates the role as create() does, inside the caller's transaction;
     * returns null and changes nothing when a role of that name exists (any case).
     *
     * @param list<string> $rightKeys registered keys only
     *
     * @throws InvalidNameException|UnknownRightException
     */
    public function createIfAbsent(string $name, array $rightKeys, bool $grantsAll = false): ?Role
    {
        $this->actor->require('core.roles.manage');
        if ($this->roles->nameTaken(trim($name))) {
            return null;
        }

        return $this->create($name, $rightKeys, $grantsAll);
    }

    /** Number of distinct principals holding the role; a member holding it in two areas counts once. */
    public function holderCount(Role $role): int
    {
        return (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(DISTINCT g.principalKey)')
            ->from(RoleGrant::class, 'g')
            ->where('g.role = :role')
            ->setParameter('role', $role)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** Deletes the role; its grants and its place in other roles' grantable lists go with it (ON DELETE CASCADE). */
    public function delete(Role $role): void
    {
        $this->actor->require('core.roles.manage');
        $this->entityManager->remove($role);
        $this->entityManager->flush();
        $this->entityManager->clear();
    }

    /**
     * Replaces the registered rights; stored keys that are not registered now are kept.
     *
     * @param list<string> $rightKeys
     * @param list<int>    $grantableRoleIds
     *
     * @throws InvalidNameException|UnknownRightException
     */
    public function update(Role $role, string $name, array $rightKeys, bool $grantsAll = false, array $grantableRoleIds = [], bool $secondFactorRequired = false): void
    {
        $this->actor->require('core.roles.manage');
        $name = $this->validName($name, $role);
        $this->checkRights($rightKeys);

        $role->rename($name);
        $role->setSecondFactorRequired($secondFactorRequired);
        foreach ($role->rightKeys() as $key) {
            if ($this->registry->has($key) && !in_array($key, $rightKeys, true)) {
                $role->removeRightKey($key);
            }
        }
        foreach ($rightKeys as $key) {
            $role->addRightKey($key);
        }
        $this->applyGrantable($role, $rightKeys, $grantsAll, $grantableRoleIds);
        $this->entityManager->flush();
    }

    /** Returns the existing grant when the same one exists. */
    public function grant(Role $role, string $principalKey, ?Area $area): RoleGrant
    {
        $this->actor->requireSystem();
        $query = $this->entityManager->createQueryBuilder()
            ->select('g')
            ->from(RoleGrant::class, 'g')
            ->where('g.role = :role AND g.principalKey = :principal')
            ->setParameter('role', $role)
            ->setParameter('principal', $principalKey)
            ->setMaxResults(1);
        if ($area === null) {
            $query->andWhere('g.area IS NULL');
        } else {
            $query->andWhere('g.area = :area')->setParameter('area', $area);
        }
        $existing = $query->getQuery()->getOneOrNullResult();
        if ($existing instanceof RoleGrant) {
            return $existing;
        }

        $grant = new RoleGrant($role, $principalKey, $area);
        $this->entityManager->persist($grant);
        $this->entityManager->flush();

        return $grant;
    }

    public function revoke(RoleGrant $grant): void
    {
        $this->actor->requireSystem();
        $this->entityManager->remove($grant);
        $this->entityManager->flush();
    }

    /**
     * @param list<string> $rightKeys
     * @param list<int>    $grantableRoleIds
     */
    private function applyGrantable(Role $role, array $rightKeys, bool $grantsAll, array $grantableRoleIds): void
    {
        if (!in_array('core.roles.grant', $rightKeys, true)) {
            $role->setGrantable(false, []);

            return;
        }
        $targets = [];
        foreach ($grantableRoleIds as $id) {
            $target = $this->roles->find($id);
            if ($target instanceof Role) {
                $targets[] = $target;
            }
        }
        $role->setGrantable($grantsAll, $targets);
    }

    /** @param list<string> $rightKeys */
    private function checkRights(array $rightKeys): void
    {
        foreach ($rightKeys as $key) {
            if (!$this->registry->has($key)) {
                throw new UnknownRightException(sprintf('The right "%s" is not registered.', $key));
            }
        }
    }

    private function validName(string $name, ?Role $except = null): string
    {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidNameException(InvalidNameException::BLANK);
        }
        if (mb_strlen($name) > 100) {
            throw new InvalidNameException(InvalidNameException::TOO_LONG);
        }
        if ($this->roles->nameTaken($name, $except)) {
            throw new InvalidNameException(InvalidNameException::TAKEN);
        }

        return $name;
    }
}
