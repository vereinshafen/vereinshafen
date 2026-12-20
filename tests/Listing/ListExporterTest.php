<?php

namespace Vereinshafen\Core\Tests\Listing;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use OpenSpout\Common\Entity\Row;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Area\AreaService;
use Vereinshafen\Core\Listing\Column;
use Vereinshafen\Core\Listing\ListDefinition;
use Vereinshafen\Core\Listing\ListExporter;
use Vereinshafen\Core\Listing\ListFilter;
use Vereinshafen\Core\Listing\ListProviderInterface;
use Vereinshafen\Core\Tests\Support\SpreadsheetFile;

/**
 * The export of a list, with areas as rows.
 */
final class ListExporterTest extends KernelTestCase
{
    #[Test]
    public function MEM_06_ExportsAllMatches(): void
    {
        self::bootKernel();
        /** @var AreaService $areas */
        $areas = self::getContainer()->get(AreaService::class);
        $expected = [];
        // More matches than one page holds.
        for ($i = 1; $i <= ListDefinition::PAGE_SIZE + 3; ++$i) {
            $name = sprintf('Bereich %02d', $i);
            $expected[] = [$name, $areas->create($name)->getId()];
        }
        $areas->create('Jugend');
        $areas->archive($areas->create('Bereich 99'));

        /** @var ListExporter $exporter */
        $exporter = self::getContainer()->get(ListExporter::class);
        $path = $exporter->export($this->areaList(), 'bereich', '-name', ['state' => 'current']);

        try {
            $rows = array_map(static fn(Row $row): array => $row->toArray(), SpreadsheetFile::rows($path));
        } finally {
            unlink($path);
        }

        self::assertSame(['Name', 'Nummer'], array_shift($rows), 'The export has the export-only column and not the one left out of it.');
        self::assertSame(array_reverse($expected), $rows, 'The export has every match of all pages in the order of the list.');
    }

    private function areaList(): ListProviderInterface
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        return new class($entityManager) implements ListProviderInterface {
            public function __construct(private readonly EntityManagerInterface $entityManager)
            {
            }

            public static function name(): string
            {
                return 'test.areas';
            }

            public function access(): string
            {
                return 'ROLE_ADMIN';
            }

            public function definition(): ListDefinition
            {
                return new ListDefinition(
                    domain: 'core',
                    columns: [
                        new Column('name', 'area.name', 'a.name', searchable: true, sortable: true),
                        new Column('status', 'area.status', 'a.archivedAt', property: 'archivedAt', exported: false),
                        new Column('id', 'area.id', 'a.id', listed: false, label: 'Nummer'),
                    ],
                    defaultSort: 'name',
                    filters: [
                        new ListFilter('state', 'area.status', 'area.title', ['current' => 'Aktuell'], static function (QueryBuilder $queryBuilder, string $value): void {
                            $queryBuilder->andWhere('a.archivedAt IS NULL');
                        }),
                    ],
                    exportKey: 'area.title'
                );
            }

            public function queryBuilder(): QueryBuilder
            {
                return $this->entityManager->createQueryBuilder()->select('a')->from(Area::class, 'a');
            }
        };
    }
}
