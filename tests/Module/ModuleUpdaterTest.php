<?php

namespace Vereinshafen\Core\Tests\Module;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Module\InstalledModule;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Module\ModuleUpdater;
use Vereinshafen\Core\Tests\Support\FolderModuleSource;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

#[SkipDatabaseRollback]
final class ModuleUpdaterTest extends ModuleTestCase
{
    #[Test]
    public function MOD_05_UpdateSwitchesOffBrokenModule(): void
    {
        self::install(on: ['alpha', 'broken_service']);

        $tester = new CommandTester((new Application(self::bootKernel(['withoutModules' => true])))->find('vereinshafen:update'));
        self::assertSame(0, $tester->execute([]), $tester->getDisplay());

        $modules = self::readState()->modules;
        self::assertFalse($modules['broken_service']->enabled);
        self::assertStringContainsString('fixture.not_there', (string) $modules['broken_service']->faulty);
        self::assertTrue($modules['alpha']->enabled);
        self::assertNull($modules['alpha']->faulty);
    }

    #[Test]
    public function MOD_05_BrokenExtensionBeforeItsModuleLeavesTheModuleOn(): void
    {
        $alpha = self::install(on: ['alpha']);
        $extension = self::writePackage('alpha_ext', ['config/services.yaml' => "services:\n    broken:\n        class: stdClass\n        public: true\n        arguments: ['@fixture.not_there']\n"], ['alpha']);
        // The extension stands before the module it needs.
        self::writeState((new ModuleState())->with(self::entry($extension))->with($alpha->modules['alpha']));

        self::update();

        $modules = self::readState()->modules;
        self::assertFalse($modules['alpha_ext']->enabled);
        self::assertStringContainsString('fixture.not_there', (string) $modules['alpha_ext']->faulty);
        self::assertTrue($modules['alpha']->enabled);
        self::assertNull($modules['alpha']->faulty);
    }

    /** @return iterable<string, array{string, bool}> */
    public static function ids(): iterable
    {
        yield 'invalid: capital letter' => ['Gamma', false];
        yield 'invalid: dash' => ['gam-ma', false];
        yield 'invalid: two underscores inside' => ['gam__ma', false];
        yield 'invalid: underscore at the end' => ['gamma_', false];
        yield 'reserved: the core' => ['core', false];
        yield 'reserved: address of the core' => ['system', false];
        yield 'reserved: asset folder of the core' => ['styles', false];
        yield 'taken' => ['alpha', false];
        yield 'begins with the id of another module' => ['alpha_extra', true];
    }

    #[Test]
    #[DataProvider('ids')]
    public function MOD_08_IdsKeepTablesApart(string $id, bool $accepted): void
    {
        $before = self::install(on: [], off: ['alpha']);
        $package = self::writePackage($id);

        self::update();

        $state = self::readState();
        self::assertEquals($before->modules['alpha'], $state->modules['alpha'] ?? null);
        if ($accepted) {
            self::assertSame([], $state->rejected);
            self::assertSame($package->package, ($state->modules[$id] ?? null)?->package);

            return;
        }
        self::assertSame(['alpha'], array_keys($state->modules));
        self::assertSame([$package->package], array_keys($state->rejected));
        self::assertStringContainsString($id, $state->rejected[$package->package]);
    }

    #[Test]
    public function MOD_09_UpdateRunsPendingMigrations(): void
    {
        $state = self::install(on: [], off: ['alpha']);
        $omega = self::packageWithTable('omega');
        self::writeState($state->with(self::entry($omega)));

        self::update();

        $state = self::readState();
        self::assertTrue($state->modules['omega']->enabled, (string) $state->modules['omega']->faulty);
        self::assertFalse($state->modules['alpha']->enabled);
        self::assertNull($state->modules['alpha']->faulty);
        $schemaManager = self::connection()->createSchemaManager();
        self::assertTrue($schemaManager->tablesExist(['omega__item']), 'The switched-on module was not migrated.');
        self::assertTrue($schemaManager->tablesExist(['alpha__item']), 'The switched-off module was not migrated.');
    }

    /** Runs the update as its command does: in an application without modules. */
    private static function update(): void
    {
        self::ensureKernelShutdown();
        self::bootKernel(['withoutModules' => true]);
        $updater = self::getContainer()->get(ModuleUpdater::class);
        self::assertInstanceOf(ModuleUpdater::class, $updater);
        $updater->update();
    }

    /** A module with one migration, which creates the table <id>__item. */
    private static function packageWithTable(string $id): InstalledModule
    {
        $module = self::writePackage($id);
        $migration = <<<'PHP'
            <?php

            namespace %s\Migrations;

            final class Version20261219000000 extends \Vereinshafen\Core\Schema\AbstractOwnedMigration
            {
                public function up(\Doctrine\DBAL\Schema\Schema $schema): void
                {
                    $this->ensureTable($schema, '%s__item', function ($table): void {
                        $this->ensureColumn($table, 'id', \Doctrine\DBAL\Types\Types::INTEGER);
                        if (!$table->getPrimaryKey()) {
                            $table->setPrimaryKey(['id']);
                        }
                    });
                }
            }

            PHP;
        $namespace = substr($module->manifest, 0, (int) strrpos($module->manifest, '\\'));
        (new Filesystem())->dumpFile($module->path . '/migrations/Version20261219000000.php', sprintf($migration, $namespace, $id));

        return FolderModuleSource::read($module->path);
    }
}
