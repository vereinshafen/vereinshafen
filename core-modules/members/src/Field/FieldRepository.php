<?php

namespace Vereinshafen\Members\Field;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Field> */
final class FieldRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Field::class);
    }

    /** @return list<Field> by position, then label */
    public function ordered(): array
    {
        return $this->fetch(false);
    }

    /** @return list<Field> those shown in the list, in the same order */
    public function listed(): array
    {
        return $this->fetch(true);
    }

    public function nextPosition(): int
    {
        return (int) $this->createQueryBuilder('f')->select('COALESCE(MAX(f.position), 0)')->getQuery()->getSingleScalarResult() + 1;
    }

    /** @return list<Field> */
    private function fetch(bool $onlyListed): array
    {
        $query = $this->createQueryBuilder('f')->orderBy('f.position')->addOrderBy('f.label');
        if ($onlyListed) {
            $query->where('f.inList = true');
        }

        return array_values(array_filter($query->getQuery()->getResult(), static fn(mixed $f): bool => $f instanceof Field));
    }
}
