<?php

namespace Vereinshafen\Core\Tests\Listing;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Area\AreaService;
use Vereinshafen\Core\Listing\Column;
use Vereinshafen\Core\Listing\ListDefinition;
use Vereinshafen\Core\Listing\ListFilter;
use Vereinshafen\Core\Listing\ListPage;
use Vereinshafen\Core\Listing\ListQuery;

/**
 * The list engine against the test database, with areas as rows: name is
 * searchable and sortable, id is sortable and the default sort, the archive
 * date is neither, except in the test of empty values.
 */
final class ListQueryTest extends KernelTestCase
{
    #[Test]
    public function UI_03_Search(): void
    {
        $this->createAreas(['Jugend', 'Jugendfeuerwehr', 'Senioren', '100% Sport', '100 Sport', 'Tor_1', 'TorX1', 'Achtung!', 'Achtung']);

        $page = $this->fetch('JUG', 'name', 1);
        self::assertSame(['Jugend', 'Jugendfeuerwehr'], $this->names($page), 'Search is a case-insensitive "contains".');
        self::assertSame(2, $page->total);

        $page = $this->fetch('ior', 'name', 1);
        self::assertSame(['Senioren'], $this->names($page), 'Search matches inside the name.');

        self::assertSame(['100% Sport'], $this->names($this->fetch('0%', 'name', 1)), '% matches literally.');
        self::assertSame(['Tor_1'], $this->names($this->fetch('r_1', 'name', 1)), '_ matches literally.');
        self::assertSame(['Achtung!'], $this->names($this->fetch('g!', 'name', 1)), '! matches literally.');
        self::assertSame([], $this->names($this->fetch('!_', 'name', 1)), '! followed by _ matches only both literally.');

        $page = $this->fetch('   ', 'name', 1);
        self::assertSame(9, $page->total, 'A blank search lists all.');
        self::assertCount(9, $page->rows);
        self::assertSame(9, $this->fetch('', 'name', 1)->total, 'An empty search lists all.');
    }

    #[Test]
    public function UI_03_Sort(): void
    {
        // Created in an order that differs from the order of the names.
        $this->createAreas(['Mitte', 'Anfang', 'Zuletzt']);

        $page = $this->fetch('', 'name', 1);
        self::assertSame(['Anfang', 'Mitte', 'Zuletzt'], $this->names($page));
        self::assertSame('name', $page->sort);

        $page = $this->fetch('', '-name', 1);
        self::assertSame(['Zuletzt', 'Mitte', 'Anfang'], $this->names($page));
        self::assertSame('-name', $page->sort);

        foreach (['archived', '-archived', 'unbekannt', '-unbekannt', ''] as $sort) {
            $page = $this->fetch('', $sort, 1);
            self::assertSame(['Mitte', 'Anfang', 'Zuletzt'], $this->names($page), sprintf('Sort "%s" falls back to the default sort.', $sort));
            self::assertSame('id', $page->sort, sprintf('Sort "%s" reports the default sort.', $sort));
        }
    }

    #[Test]
    public function UI_03_Paging(): void
    {
        $names = [];
        for ($i = 1; $i <= 30; ++$i) {
            $names[] = sprintf('Bereich %02d', $i);
        }
        $this->createAreas($names);

        $first = $this->fetch('', 'name', 1);
        self::assertSame(ListDefinition::PAGE_SIZE, count($first->rows));
        self::assertSame(25, count($first->rows));
        self::assertSame(array_slice($names, 0, 25), $this->names($first));
        self::assertSame(30, $first->total);
        self::assertSame(2, $first->pageCount);
        self::assertSame(1, $first->page);

        $second = $this->fetch('', 'name', 2);
        self::assertSame(array_slice($names, 25), $this->names($second));
        self::assertSame(2, $second->page);
        self::assertSame(2, $second->pageCount);
        self::assertSame(30, $second->total);

        $beyond = $this->fetch('', 'name', 7);
        self::assertSame(2, $beyond->page, 'A page beyond the last is clamped to the last.');
        self::assertSame(array_slice($names, 25), $this->names($beyond));

        foreach ([0, -3] as $below) {
            $page = $this->fetch('', 'name', $below);
            self::assertSame(1, $page->page, sprintf('Page %d is clamped to the first.', $below));
            self::assertSame(array_slice($names, 0, 25), $this->names($page));
        }
    }

    #[Test]
    public function UI_03_Filters(): void
    {
        $this->createAreas(['Jugend', 'Jugendfeuerwehr', 'Senioren', 'Tanz']);
        $this->archive('Jugendfeuerwehr', '2026-01-31');
        $this->archive('Tanz', '2026-02-28');
        $definition = new ListDefinition(
            domain: 'core',
            columns: [new Column('name', 'area.name', 'a.name', searchable: true, sortable: true)],
            defaultSort: 'name',
            filters: [
                new ListFilter('state', 'area.status', 'area.title', ['current' => 'Aktuell', 'archived' => 'Archiviert'], static function (QueryBuilder $queryBuilder, string $value): void {
                    $queryBuilder->andWhere($value === 'archived' ? 'a.archivedAt IS NOT NULL' : 'a.archivedAt IS NULL');
                }),
            ]
        );

        $page = $this->listQuery()->fetch($definition, $this->queryBuilder(), '', 'name', 1, ['state' => 'archived']);
        self::assertSame(['Jugendfeuerwehr', 'Tanz'], $this->names($page), 'A filter narrows the rows.');
        self::assertSame(2, $page->total, 'A filter narrows the total.');

        $page = $this->listQuery()->fetch($definition, $this->queryBuilder(), 'jug', 'name', 1, ['state' => 'archived']);
        self::assertSame(['Jugendfeuerwehr'], $this->names($page), 'Filter and search apply together.');
        self::assertSame(1, $page->total);

        $ignored = [
            'an unknown filter' => ['unbekannt' => 'archived'],
            'a value that is no choice' => ['state' => 'unbekannt'],
            'a nested value' => ['state' => ['archived']],
        ];
        foreach ($ignored as $case => $filters) {
            $page = $this->listQuery()->fetch($definition, $this->queryBuilder(), '', 'name', 1, $filters);
            self::assertSame(['Jugend', 'Jugendfeuerwehr', 'Senioren', 'Tanz'], $this->names($page), sprintf('%s is ignored.', ucfirst($case)));
            self::assertSame(4, $page->total);
        }
    }

    #[Test]
    public function UI_03_EmptyValuesLast(): void
    {
        $this->createAreas(['Spät', 'Ohne Datum', 'Früh']);
        $this->archive('Spät', '2026-02-28');
        $this->archive('Früh', '2026-01-31');
        $definition = new ListDefinition(
            domain: 'core',
            columns: [new Column('archived', 'area.status', 'a.archivedAt', property: 'archivedAt', sortable: true)],
            defaultSort: 'archived'
        );

        $page = $this->listQuery()->fetch($definition, $this->queryBuilder(), '', 'archived', 1);
        self::assertSame(['Früh', 'Spät', 'Ohne Datum'], $this->names($page), 'Ascending, the row without a value comes last.');

        $page = $this->listQuery()->fetch($definition, $this->queryBuilder(), '', '-archived', 1);
        self::assertSame(['Spät', 'Früh', 'Ohne Datum'], $this->names($page), 'Descending, the row without a value comes last.');
    }

    private function definition(): ListDefinition
    {
        return new ListDefinition(
            domain: 'core',
            columns: [
                new Column('name', 'area.name', 'a.name', searchable: true, sortable: true),
                new Column('id', 'area.id', 'a.id', sortable: true),
                new Column('archived', 'area.archived', 'a.archivedAt', property: 'archivedAt'),
            ],
            defaultSort: 'id'
        );
    }

    private function queryBuilder(): QueryBuilder
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        return $entityManager->createQueryBuilder()->select('a')->from(Area::class, 'a');
    }

    private function fetch(string $search, string $sort, int $page): ListPage
    {
        return $this->listQuery()->fetch($this->definition(), $this->queryBuilder(), $search, $sort, $page);
    }

    private function listQuery(): ListQuery
    {
        /** @var ListQuery $query */
        $query = self::getContainer()->get(ListQuery::class);

        return $query;
    }

    private function archive(string $name, string $date): void
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $area = $entityManager->getRepository(Area::class)->findOneBy(['name' => $name]);
        self::assertInstanceOf(Area::class, $area);
        $area->archiveAt(new DateTimeImmutable($date));
        $entityManager->flush();
    }

    /** @param list<string> $names created in this order */
    private function createAreas(array $names): void
    {
        self::bootKernel();
        /** @var AreaService $areas */
        $areas = self::getContainer()->get(AreaService::class);
        foreach ($names as $name) {
            $areas->create($name);
        }
    }

    /** @return list<string> */
    private function names(ListPage $page): array
    {
        $names = [];
        foreach ($page->rows as $row) {
            self::assertInstanceOf(Area::class, $row);
            $names[] = $row->getName();
        }

        return $names;
    }
}
