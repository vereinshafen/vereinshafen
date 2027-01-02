<?php

namespace Vereinshafen\Tests\Module;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;

final class PendingMigrationRunnerTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    private const string MIGRATIONS = 'Vereinshafen\\Fixture\\Migrations\\';

    // Removes what earlier runs of the fixture module left in the database,
    // and the cache folders: their marker "migrations-done" would skip the
    // migrations of a module state an earlier test class has used already.
    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        $stateCacheFolders = dirname($kernel->getCacheDir());
        $connection = self::connection();
        $schemaManager = $connection->createSchemaManager();
        foreach (['fixture_note', 'fixture_tag', 'fixture_run_log'] as $table) {
            if ($schemaManager->tablesExist([$table])) {
                $schemaManager->dropTable($table);
            }
        }
        if ($schemaManager->tablesExist(['doctrine_migration_versions'])) {
            $versions = $connection->createQueryBuilder()
                ->select('version')
                ->from('doctrine_migration_versions')
                ->fetchFirstColumn();
            foreach ($versions as $version) {
                if (str_starts_with((string) $version, self::MIGRATIONS)) {
                    $connection->delete('doctrine_migration_versions', ['version' => $version]);
                }
            }
        }
        self::ensureKernelShutdown();
        new Filesystem()->remove($stateCacheFolders);
    }

    // The tests that skip the rollback commit the users they created.
    protected function tearDown(): void
    {
        self::bootKernel();
        self::connection()->createQueryBuilder()->delete('app_user')->executeStatement();
        parent::tearDown();
    }

    public function testMOD_13_Enable(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');

        self::administratorClient()->request('GET', '/fixture');

        self::assertResponseIsSuccessful();
        self::assertTrue(self::connection()->createSchemaManager()->tablesExist(['fixture_note']));
    }

    public function testMOD_13_Update(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');
        $client = self::administratorClient();
        $client->request('GET', '/fixture');
        self::assertResponseIsSuccessful();

        self::copyModule('fixture-v2');
        $client->request('GET', '/fixture');

        self::assertResponseIsSuccessful();
        self::assertTrue(self::connection()->createSchemaManager()->tablesExist(['fixture_tag']));
        self::assertStringContainsString('Testmodul, Fassung 2', (string) $client->getResponse()->getContent());
    }

    #[SkipDatabaseRollback]
    public function testMOD_13_SeveralRequests(): void
    {
        self::copyModule('fixture-v2');
        self::enableModules('fixture');

        $processes = [];
        for ($i = 0; $i < 6; ++$i) {
            $process = new Process(['php', __DIR__ . '/request.php', self::modulesDirectory()], timeout: 60);
            $process->start();
            $processes[] = $process;
        }
        foreach ($processes as $process) {
            $process->wait();
            self::assertSame('302', $process->getOutput(), $process->getErrorOutput());
        }

        self::bootKernel();
        $runs = self::connection()->createQueryBuilder()
            ->select('version', 'COUNT(*)')
            ->from('fixture_run_log')
            ->groupBy('version')
            ->orderBy('version')
            ->fetchAllKeyValue();
        self::assertSame([
            self::MIGRATIONS . 'Version20261231000001_CreateFixtureTables' => 1,
            self::MIGRATIONS . 'Version20261231000002_CreateFixtureTag' => 1
        ], array_map(intval(...), $runs));
    }

    #[SkipDatabaseRollback]
    public function testMOD_34_ModuleForeignKeyOnEmptyDatabase(): void
    {
        self::copyModule('places', 'places');
        self::enableModules('places');
        $kernel = self::bootKernel();
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $tester = new ApplicationTester($application);
        $tester->run(['command' => 'doctrine:schema:drop', '--full-database' => true, '--force' => true]);
        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::ensureKernelShutdown();
        new Filesystem()->remove(dirname($kernel->getCacheDir()));

        self::administratorClient()->request('GET', '/places');

        self::assertResponseIsSuccessful();
        $connection = self::connection();
        $foreignKeys = $connection->createSchemaManager()
            ->introspectTableForeignKeyConstraintsByUnquotedName('places_place');
        $referencedTables = [];
        foreach ($foreignKeys as $foreignKey) {
            $referencedTables[] = $foreignKey->getReferencedTableName()->getUnqualifiedName()->getValue();
        }
        self::assertContains('area', $referencedTables);
        // The table was created anew by this request, so its rows stand in the order the migrations ran.
        $versions = $connection->createQueryBuilder()
            ->select('version')
            ->from('doctrine_migration_versions')
            ->fetchFirstColumn();
        $createArea = array_search('Vereinshafen\\Migrations\\Version20270102100050_CreateArea', $versions, true);
        $createPlace = array_search(
            'Vereinshafen\\Ablage\\Migrations\\Version20270102120000_CreatePlacesPlace',
            $versions,
            true
        );
        self::assertIsInt($createArea);
        self::assertIsInt($createPlace);
        self::assertLessThan($createPlace, $createArea);
    }

    private static function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }
}
