<?php

namespace Vereinshafen\Finance\Category;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Vereinshafen\Core\Listing\Column;
use Vereinshafen\Core\Listing\ListDefinition;
use Vereinshafen\Core\Listing\ListProviderInterface;
use Vereinshafen\Finance\FinanceModule;

/** The list of all categories, archived ones included. */
final class CategoryList implements ListProviderInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UrlGeneratorInterface $urls,
        private readonly TaxSpheres $spheres,
    ) {
    }

    public static function name(): string
    {
        return 'finance.categories';
    }

    public function access(): string
    {
        return FinanceModule::CONFIGURE;
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            domain: 'finance',
            columns: [
                new Column('name', 'category.name', 'c.name', searchable: true, sortable: true),
                new Column('kind', 'category.kind', 'c.kind', sortable: true, template: '@Finance/category/_kind.html.twig'),
                new Column('position', 'category.position', 'c.position', sortable: true),
                ...($this->spheres->enabled() ? [new Column('sphere', 'category.sphere', 'c.sphere', sortable: true, template: '@Finance/category/_sphere.html.twig')] : []),
                new Column('status', 'category.status', 'c.archivedAt', property: 'archived', template: '@Finance/category/_status.html.twig'),
            ],
            defaultSort: 'position',
            rowLink: fn(object $row): string => $this->urls->generate('finance_category_edit', ['id' => $row instanceof Category ? $row->getId() : 0]),
            emptyKey: 'category.empty',
        );
    }

    public function queryBuilder(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('c')->from(Category::class, 'c');
    }
}
