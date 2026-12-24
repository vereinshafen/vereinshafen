<?php

namespace Vereinshafen\Core\Access;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Core\Role\Role;
use Vereinshafen\Core\Role\RoleGrant;
use Vereinshafen\Core\Security\PrincipalInterface;

#[Autoconfigure(public: true)]
final class AccessControl
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly RightRegistry $registry,
    ) {
    }

    /**
     * An unregistered right is refused for everyone, the administrator may use every registered one;
     * otherwise a grant of a role with the right is needed, without area or for $areaId. Without
     * $areaId, or for a right that is not area-scoped, any grant counts.
     */
    public function allows(PrincipalInterface $principal, string $right, ?int $areaId): bool
    {
        $definition = $this->registry->get($right);
        if ($definition === null) {
            return false;
        }
        if ($principal->isAdministrator()) {
            return true;
        }

        $query = $this->grantQuery($principal, $right)->select('COUNT(g.id)');
        if ($areaId !== null && $definition->areaScoped) {
            $query->andWhere('g.area IS NULL OR IDENTITY(g.area) = :area')->setParameter('area', $areaId);
        }

        return (int) $query->getQuery()->getSingleScalarResult() > 0;
    }

    public function areasFor(PrincipalInterface $principal, string $right): AreaSelection
    {
        if (!$this->registry->has($right)) {
            return AreaSelection::only([]);
        }
        if ($principal->isAdministrator()) {
            return AreaSelection::all();
        }

        $rows = $this->grantQuery($principal, $right)
            ->select('IDENTITY(g.area) AS area')
            ->distinct()
            ->getQuery()
            ->getScalarResult();
        $ids = [];
        foreach ($rows as $row) {
            if ($row['area'] === null) {
                return AreaSelection::all();
            }
            $ids[] = (int) $row['area'];
        }

        return AreaSelection::only($ids);
    }

    private function grantQuery(PrincipalInterface $principal, string $right): \Doctrine\ORM\QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->from(RoleGrant::class, 'g')
            ->join('g.role', 'r')
            ->join('r.rights', 'rr')
            ->where('g.principalKey = :principal AND rr.rightKey = :right')
            ->setParameter('principal', $principal->key())
            ->setParameter('right', $right);
    }
}
