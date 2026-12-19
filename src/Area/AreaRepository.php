<?php

namespace Vereinshafen\Core\Area;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Area> */
final class AreaRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Area::class);
    }

    /** @return list<Area> not archived, by name */
    public function active(): array
    {
        $areas = $this->createQueryBuilder('a')
            ->where('a.archivedAt IS NULL')
            ->orderBy('a.name')
            ->getQuery()
            ->getResult();

        return array_values(array_filter($areas, static fn(mixed $area): bool => $area instanceof Area));
    }

    /** @throws AreaNotFoundException */
    public function get(int $id): Area
    {
        return $this->find($id) ?? throw new AreaNotFoundException('No area with id ' . $id);
    }

    /** Whether another area has this name, ignoring case; archived areas count. */
    public function nameTaken(string $name, ?Area $except = null): bool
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
