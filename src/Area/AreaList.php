<?php

namespace Vereinshafen\Core\Area;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Vereinshafen\Core\Listing\Column;
use Vereinshafen\Core\Listing\ListDefinition;
use Vereinshafen\Core\Listing\ListProviderInterface;

/** The list of all areas, archived ones included, for the administrator. */
final class AreaList implements ListProviderInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    public static function name(): string
    {
        return 'core.areas';
    }

    public function access(): string
    {
        return 'core.roles.manage';
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            domain: 'core',
            columns: [
                new Column('name', 'area.name', 'a.name', searchable: true, sortable: true),
                new Column('status', 'area.status', 'a.archivedAt', template: 'area/_status.html.twig', value: static fn(object $row): bool => $row instanceof Area && $row->isArchived()),
            ],
            defaultSort: 'name',
            rowLink: fn(object $row): string => $this->urls->generate('core_area_edit', ['id' => $row instanceof Area ? $row->getId() : 0])
        );
    }

    public function queryBuilder(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('a')->from(Area::class, 'a');
    }
}
