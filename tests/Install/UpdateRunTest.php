<?php

namespace Vereinshafen\Core\Tests\Install;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use FilesystemIterator;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\DoctrineDbalStore;
use Throwable;
use Vereinshafen\Core\Install\InstalledVersion;
use Vereinshafen\Core\Install\UpdateRun;
use Vereinshafen\Core\Module\InstalledModule;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Step\StepProgress;
use Vereinshafen\Core\Step\StepRun;
use Vereinshafen\Core\Step\StepsInterface;
use Vereinshafen\Core\Step\StepStatus;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;
use Vereinshafen\Core\Tests\Support\WritesPublicAssets;
use Vereinshafen\Core\Version;

#[SkipDatabaseRollback]
#[WritesPublicAssets]
final class UpdateRunTest extends ModuleTestCase
{
    /** At most this many requests for one run; a run that needs more does not end. */
    private const int MAX_REQUESTS = 100;

    private bool $assetsBefore = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assetsBefore = is_dir(self::publicAssets());
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            if (!$this->assetsBefore) {
                (new Filesystem())->remove(self::publicAssets());
            }
        }
    }

    #[Test]
    public function HOST_05_ContinuesAtItsStep(): void
    {
        $marker = 'update-probe-' . bin2hex(random_bytes(6));
        $blocker = self::dataDir() . '/block-migration';
        $module = self::copiedModule($marker, $blocker);
        self::writeState((new ModuleState())->with(self::entry($module)));
        file_put_contents(self::dataDir() . '/installed.json', json_encode(['version' => '0.0.1']));

        $config = ['DATABASE_URL' => self::databaseUrl()];
        $steps = (new UpdateRun(dirname(__DIR__, 2), $config))->steps();
        $migrate = array_search('migrate:gamma', $steps, true);
        self::assertIsInt($migrate, 'The update has no migration step of the copied module: ' . implode(', ', $steps));
        $before = array_slice($steps, 0, $migrate);

        // Requests until every step before the migration of the module is done; each saves the state at its end.
        $i = 0;
        do {
            $progress = $this->request($config)[0];
            self::assertSame(StepStatus::Working, $progress->status, (string) $progress->error);
        } while (++$i < self::MAX_REQUESTS && $progress->done < $migrate);
        self::assertSame($migrate, $progress->done);

        // A request killed in the migration step: the first migration is applied, the second does not end, nothing is saved.
        touch($blocker);
        $killed = null;
        try {
            $run = new UpdateRun(dirname(__DIR__, 2), $config);
            for ($data = $run->work('migrate:gamma', null), $i = 0; $data !== null && $i < self::MAX_REQUESTS; ++$i) {
                $data = $run->work('migrate:gamma', $data);
            }
        } catch (Throwable $killed) {
        }
        self::assertNotNull($killed, 'The blocked migration ran.');

        // The next request continues at that step; the step fails and is repeated by the call after it.
        [$progress, $calls] = $this->request($config);
        self::assertSame(StepStatus::Failed, $progress->status);
        self::assertSame('migrate:gamma', $progress->step);
        self::assertSame(['migrate:gamma'], $calls);

        unlink($blocker);
        $later = [];
        for ($i = 0; $i < self::MAX_REQUESTS && $progress->status !== StepStatus::Done; ++$i) {
            [$progress, $calls] = $this->request($config);
            self::assertNotSame(StepStatus::Failed, $progress->status, (string) $progress->error);
            $later = [...$later, ...$calls];
        }
        self::assertSame(StepStatus::Done, $progress->status);
        self::assertSame('migrate:gamma', $later[0] ?? null, 'The failed step was not repeated first.');
        self::assertSame([], array_values(array_intersect($later, $before)), 'A step before the interrupted one ran again.');

        $tables = self::connection()->createSchemaManager()->listTableNames();
        self::assertContains('gamma__first', $tables);
        self::assertContains('gamma__second', $tables);

        $response = (new UpdateRun(dirname(__DIR__, 2), $config))->handle('/login');
        self::assertNotNull($response);
        self::assertSame(303, $response->status);
        self::assertSame('/login', $response->headers['Location'] ?? null);
        self::assertSame(Version::CURRENT, (new InstalledVersion(self::dataDir()))->read());
        self::assertFileDoesNotExist(self::dataDir() . '/run/update.json');
        self::assertTrue(self::compiled($marker), 'The assets of the copied module are not compiled.');
    }

    /**
     * One request of the run "update" as the update page makes it, with a new run and new steps.
     *
     * @param array<string, mixed> $config
     *
     * @return array{StepProgress, list<string>} the progress and the steps work() was called for
     */
    private function request(array $config): array
    {
        $run = new UpdateRun(dirname(__DIR__, 2), $config);
        $recorder = new class($run) implements StepsInterface {
            /** @var list<string> */
            public array $calls = [];

            public function __construct(private readonly UpdateRun $run)
            {
            }

            public function steps(): array
            {
                return $this->run->steps();
            }

            public function work(string $step, ?array $data): ?array
            {
                $this->calls[] = $step;

                return $this->run->work($step, $data);
            }
        };
        $locks = new LockFactory(new DoctrineDbalStore(self::connection(), ['db_table' => 'core__lock']));
        $progress = (new StepRun('update', self::dataDir() . '/run', $locks))->advance($recorder);

        return [$progress, $recorder->calls];
    }

    /**
     * A copied module "gamma" with two migrations, the second throwing while $blocker exists, and a CSS asset holding $marker.
     */
    private static function copiedModule(string $marker, string $blocker): InstalledModule
    {
        $module = self::writePackage('gamma');
        $namespace = substr($module->manifest, 0, (int) strrpos($module->manifest, '\\')) . '\Migrations';
        $migration = static fn(string $version, string $table, string $guard): string => sprintf(
            <<<'PHP'
                <?php

                namespace %1$s;

                use Doctrine\DBAL\Schema\Schema;
                use Doctrine\DBAL\Types\Types;
                use Vereinshafen\Core\Schema\AbstractOwnedMigration;

                final class Version%2$s extends AbstractOwnedMigration
                {
                    public function up(Schema $schema): void
                    {
                        %4$s
                        $this->ensureTable($schema, %3$s, function ($table): void {
                            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
                            if (!$table->getPrimaryKey()) {
                                $table->setPrimaryKey(['id']);
                            }
                        });
                    }

                    public function down(Schema $schema): void
                    {
                        $this->dropTableIfExists($schema, %3$s);
                    }
                }

                PHP,
            $namespace,
            $version,
            var_export($table, true),
            $guard
        );
        $filesystem = new Filesystem();
        $filesystem->dumpFile($module->path . '/migrations/Version20261201000000.php', $migration('20261201000000', 'gamma__first', ''));
        $filesystem->dumpFile($module->path . '/migrations/Version20261202000000.php', $migration(
            '20261202000000',
            'gamma__second',
            sprintf('if (is_file(%s)) { throw new \%s(\'Blocked by the test.\'); }', var_export($blocker, true), RuntimeException::class)
        ));
        $filesystem->dumpFile($module->path . '/assets/gamma.css', sprintf("/* %s */\nbody { color: inherit; }\n", $marker));

        return InstalledModule::fromFolder($module->path);
    }

    private static function publicAssets(): string
    {
        return dirname(__DIR__, 2) . '/public/assets';
    }

    private static function compiled(string $marker): bool
    {
        if (!is_dir(self::publicAssets())) {
            return false;
        }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::publicAssets(), FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof SplFileInfo && $file->isFile() && str_contains((string) file_get_contents($file->getPathname()), $marker)) {
                return true;
            }
        }

        return false;
    }
}
