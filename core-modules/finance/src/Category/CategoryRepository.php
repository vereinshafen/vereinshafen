<?php

namespace Vereinshafen\Finance\Category;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Category> */
final class CategoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Category::class);
    }

    /**
     * Not archived: income first, then position, then name.
     *
     * @param list<Category> $also
     *
     * @return list<Category>
     */
    public function active(array $also = []): array
    {
        $categories = $this->createQueryBuilder('c')->where('c.archivedAt IS NULL')->getQuery()->getResult();
        foreach ($also as $category) {
            if (!in_array($category, $categories, true)) {
                $categories[] = $category;
            }
        }
        usort($categories, static fn(Category $a, Category $b): int => [$a->getKind() === CategoryKind::Income ? 0 : 1, $a->getPosition(), $a->getName()]
            <=> [$b->getKind() === CategoryKind::Income ? 0 : 1, $b->getPosition(), $b->getName()]);

        return $categories;
    }

    public function nextPosition(CategoryKind $kind): int
    {
        return (int) $this->createQueryBuilder('c')->select('MAX(c.position)')->where('c.kind = :kind')->setParameter('kind', $kind)->getQuery()->getSingleScalarResult() + 1;
    }

    /** Within the kind, ignoring case, archived ones count. */
    public function nameTaken(string $name, CategoryKind $kind, ?Category $except = null): bool
    {
        $query = $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->where('LOWER(c.name) = :name')
            ->andWhere('c.kind = :kind')
            ->setParameter('name', mb_strtolower($name))
            ->setParameter('kind', $kind);
        if ($except?->getId() !== null) {
            $query->andWhere('c.id <> :id')->setParameter('id', $except->getId());
        }

        return (int) $query->getQuery()->getSingleScalarResult() > 0;
    }
}
