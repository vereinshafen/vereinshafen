<?php

namespace Vereinshafen\Core\Tests\Support;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Vereinshafen\Core\Schema\MigrationRunner;

/** Checks for a module that its migrations produce exactly the tables its entities declare. */
#[SkipDatabaseRollback]
abstract class SchemaContractTestCase extends ModuleTestCase
{
    protected static function assertMigrationsMatchEntities(string $id): void
    {
        $modules = self::withRequired($id);
        self::install(on: $modules);
        $container = self::getContainer();
        $runner = $container->get(MigrationRunner::class);
        self::assertInstanceOf(MigrationRunner::class, $runner);
        foreach ($modules as $module) {
            $runner->migrate($module);
        }

        $entityManager = $container->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $connection = $entityManager->getConnection();
        $schemaManager = $connection->createSchemaManager();
        // The schema filter of the application leaves out the version tables.
        $migrated = $schemaManager->introspectSchema();
        $declared = (new SchemaTool($entityManager))->getSchemaFromMetadata($entityManager->getMetadataFactory()->getAllMetadata());

        $own = static fn(string $name): bool => str_starts_with($name, $id . '__');
        $names = [];
        foreach ($declared->getTables() as $table) {
            $names[] = $table->getName();
        }
        self::assertNotSame([], array_filter($names, $own), sprintf('The module "%s" declares no table.', $id));

        $diff = $schemaManager->createComparator()->compareSchemas($migrated, $declared);
        $differences = [];
        foreach ($diff->getCreatedTables() as $table) {
            $differences[$table->getName()] = 'is declared by an entity but not created by a migration';
        }
        foreach ($diff->getDroppedTables() as $table) {
            $differences[$table->getName()] = 'is created by a migration but not declared by an entity';
        }
        foreach ($diff->getAlteredTables() as $tableDiff) {
            $differences[$tableDiff->getOldTable()->getName()] = 'differs: ' . implode('; ', $connection->getDatabasePlatform()->getAlterTableSQL($tableDiff));
        }
        self::assertSame([], array_filter($differences, $own, ARRAY_FILTER_USE_KEY), 'Migrations and entities do not match.');
    }

    /** @return list<string> the module after all it requires */
    private static function withRequired(string $id): array
    {
        $required = array_map(self::withRequired(...), self::entry($id)->requires);

        return array_values(array_unique([...array_merge(...$required), $id]));
    }
}
