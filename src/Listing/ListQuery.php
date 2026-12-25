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
     * Search: lower-cased "contains" over the searchable columns and search fields (OR), with ESCAPE '!' for ! % _;
     * a blank search lists all. Filters: only known ones with one of their choices. Sort: a sortable column,
     * "-" for descending, else the default sort; rows without a value come last in both directions, ties are
     * broken by the root id. Page: clamped to 1..pageCount (pageCount at least 1).
     *
     * @param array<array-key, mixed> $filters
     */
    public function fetch(ListDefinition $definition, QueryBuilder $queryBuilder, string $search, string $sort, int $page, array $filters = []): ListPage
    {
        [$query, $effective] = $this->prepare($definition, $queryBuilder, $search, $sort, $filters);

        $paginator = new Paginator($query->getQuery(), false);
        $total = count($paginator);
        $pageCount = max(1, (int) ceil($total / ListDefinition::PAGE_SIZE));
        $page = min(max(1, $page), $pageCount);

        $paginator->getQuery()
            ->setFirstResult(($page - 1) * ListDefinition::PAGE_SIZE)
            ->setMaxResults(ListDefinition::PAGE_SIZE);

        return new ListPage(iterator_to_array($paginator, false), $total, $page, $pageCount, $effective);
    }

    /**
     * Every match in the order of fetch().
     *
     * @param array<array-key, mixed> $filters
     *
     * @return list<object>
     */
    public function all(ListDefinition $definition, QueryBuilder $queryBuilder, string $search, string $sort, array $filters = []): array
    {
        [$query] = $this->prepare($definition, $queryBuilder, $search, $sort, $filters);

        return iterator_to_array(new Paginator($query->getQuery(), false), false);
    }

    /**
     * @param array<array-key, mixed> $filters
     * @param list<int>|null          $only
     *
     * @return list<int> root ids matching search and filters (and $only when given), ascending
     */
    public function ids(ListDefinition $definition, QueryBuilder $queryBuilder, string $search, array $filters = [], ?array $only = null): array
    {
        [$query] = $this->prepare($definition, $queryBuilder, $search, '', $filters);
        $root = $query->getRootAliases()[0];
        // @phpstan-ignore vereinshafen.queryText (the root alias of the query, set in code, never user input), vereinshafen.queryText (the root alias of the query, set in code, never user input)
        $query->resetDQLPart('orderBy')->select(sprintf('DISTINCT %s.id', $root))->orderBy($root . '.id', 'ASC');
        if ($only !== null) {
            // @phpstan-ignore vereinshafen.queryText (the root alias of the query, set in code, never user input)
            $query->andWhere(sprintf('%s.id IN (:list_only)', $root))->setParameter('list_only', $only);
        }

        return array_values(array_map(static fn(mixed $id): int => (int) $id, $query->getQuery()->getSingleColumnResult()));
    }

    /**
     * @param array<array-key, mixed> $filters
     *
     * @return array{QueryBuilder, string} the query and the effective sort
     */
    private function prepare(ListDefinition $definition, QueryBuilder $queryBuilder, string $search, string $sort, array $filters): array
    {
        $query = clone $queryBuilder;
        $root = $query->getRootAliases()[0];

        $term = trim($search);
        if ($term !== '') {
            $fields = $definition->searchFields;
            foreach ($definition->columns as $column) {
                if ($column->searchable) {
                    $fields[] = $column->field;
                }
            }
            $conditions = new Orx();
            foreach ($fields as $field) {
                $conditions->add(sprintf("LOWER(%s) LIKE :list_search ESCAPE '!'", $field));
            }
            if ($conditions->getParts() !== []) {
                $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term));
                $query->andWhere($conditions)->setParameter('list_search', '%' . $escaped . '%');
            }
        }

        foreach ($definition->activeFilters($filters) as $name => $value) {
            foreach ($definition->filters as $filter) {
                if ($filter->name === $name) {
                    ($filter->apply)($query, $value);
                }
            }
        }

        $effective = $this->sortable($definition, $sort) ? $sort : $definition->defaultSort;
        $column = $definition->column(ltrim($effective, '-'));
        if ($column !== null) {
            $orderField = $column->sortField ?? $column->field;
            if (preg_match('/^\w+\.\w+$/', $orderField) === 1) {
                // @phpstan-ignore vereinshafen.queryText (the sort field of a column of the list definition, written in code; its form is checked just above)
                $query->orderBy(sprintf('CASE WHEN %s IS NULL THEN 1 ELSE 0 END', $orderField));
            }
            // @phpstan-ignore vereinshafen.queryText (the sort field of a column of the list definition, written in code)
            $query->addOrderBy($orderField, str_starts_with($effective, '-') ? 'DESC' : 'ASC');
        }
        // @phpstan-ignore vereinshafen.queryText (the root alias of the query, set in code, never user input)
        $query->addOrderBy($root . '.id', 'ASC');

        return [$query, $effective];
    }

    private function sortable(ListDefinition $definition, string $sort): bool
    {
        $column = $definition->column(ltrim($sort, '-'));

        return $column !== null && $column->sortable;
    }
}
