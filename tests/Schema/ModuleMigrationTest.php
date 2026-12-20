<?php

namespace Vereinshafen\Core\Tests\Schema;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Vereinshafen\Core\Schema\MigrationRunner;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

#[SkipDatabaseRollback]
final class ModuleMigrationTest extends ModuleTestCase
{
    #[Test]
    public function MOD_08_ForeignTableStaysUnchanged(): void
    {
        self::install(on: [], off: ['foreign']);
        $schemaManager = self::connection()->createSchemaManager();
        // The version tables are hidden by the schema filter of the application.
        $before = $schemaManager->introspectSchema();

        $refusal = null;
        try {
            self::runner()->migrate('foreign');
        } catch (RuntimeException $caught) {
            $refusal = $caught;
        }
        self::assertNotNull($refusal, 'The migration was not refused.');
        self::assertStringContainsString('core__area', $refusal->getMessage());

        $difference = $schemaManager->createComparator()->compareSchemas($before, $schemaManager->introspectSchema());
        self::assertTrue($difference->isEmpty(), 'The refused migration changed the database.');
    }

    #[Test]
    public function MOD_09_InterruptedRunIsRepeated(): void
    {
        self::install(on: [], off: ['alpha']);
        $connection = self::connection();
        $schemaManager = $connection->createSchemaManager();
        $coreVersions = self::versions('core');

        $run = self::runner()->migrate('alpha');
        self::assertCount(1, $run);
        self::assertSame($run, self::versions('alpha'));
        self::assertSame($coreVersions, self::versions('core'));
        self::assertTrue($schemaManager->introspectTable('alpha__item')->hasIndex('idx_alpha__item_name'));
        self::assertSame([], self::runner()->migrate('alpha'), 'The migration ran a second time.');

        // Interrupted after the table: the index and the record are missing.
        $connection->insert('alpha__item', ['name' => 'Anker']);
        $schemaManager->dropIndex('idx_alpha__item_name', 'alpha__item');
        $connection->executeStatement('DELETE FROM alpha__migration_versions');

        self::assertSame($run, self::runner()->migrate('alpha'));
        self::assertSame($run, self::versions('alpha'));
        self::assertTrue($schemaManager->introspectTable('alpha__item')->hasIndex('idx_alpha__item_name'));
        self::assertSame(['Anker'], $connection->fetchFirstColumn('SELECT name FROM alpha__item'));
    }

    /** @return list<mixed> the recorded migrations of an owner */
    private static function versions(string $owner): array
    {
        return self::connection()->fetchFirstColumn(sprintf('SELECT version FROM %s__migration_versions ORDER BY version', $owner));
    }

    private static function runner(): MigrationRunner
    {
        $runner = self::getContainer()->get(MigrationRunner::class);
        self::assertInstanceOf(MigrationRunner::class, $runner);

        return $runner;
    }
}
