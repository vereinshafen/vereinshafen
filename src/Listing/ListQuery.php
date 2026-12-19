<?php

namespace Vereinshafen\Core\Listing;

use Doctrine\ORM\Query\Expr\Orx;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;

#[Autoconfigure(public: true)]
final class ListQuery
{
    /**
     * Search: lower-cased "contains" over the searchable columns (OR), with ESCAPE '!' for ! % _;
     * a blank search lists all. Sort: a sortable column, "-" for descending, else the default sort;
     * ties are broken by the root id. Page: clamped to 1..pageCount (pageCount at least 1).
     */
    public function fetch(ListDefinition $definition, QueryBuilder $queryBuilder, string $search, string $sort, int $page): ListPage
    {
        $query = clone $queryBuilder;
        $root = $query->getRootAliases()[0];

        $term = trim($search);
        if ($term !== '') {
            $conditions = new Orx();
            foreach ($definition->columns as $column) {
                if ($column->searchable) {
                    $conditions->add(sprintf("LOWER(%s) LIKE :list_search ESCAPE '!'", $column->field));
                }
            }
            if ($conditions->getParts() !== []) {
                $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term));
                $query->andWhere($conditions)->setParameter('list_search', '%' . $escaped . '%');
            }
        }

        $effective = $this->sortable($definition, $sort) ? $sort : $definition->defaultSort;
        $column = $definition->column(ltrim($effective, '-'));
        if ($column !== null) {
            $query->orderBy($column->field, str_starts_with($effective, '-') ? 'DESC' : 'ASC');
        }
        $query->addOrderBy($root . '.id', 'ASC');

        $paginator = new Paginator($query->getQuery(), false);
        $total = count($paginator);
        $pageCount = max(1, (int) ceil($total / ListDefinition::PAGE_SIZE));
        $page = min(max(1, $page), $pageCount);

        $paginator->getQuery()
            ->setFirstResult(($page - 1) * ListDefinition::PAGE_SIZE)
            ->setMaxResults(ListDefinition::PAGE_SIZE);

        return new ListPage(iterator_to_array($paginator, false), $total, $page, $pageCount, $effective);
    }

    private function sortable(ListDefinition $definition, string $sort): bool
    {
        $column = $definition->column(ltrim($sort, '-'));

        return $column !== null && $column->sortable;
    }
}
