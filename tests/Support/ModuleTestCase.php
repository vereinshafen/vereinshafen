<?php

namespace Vereinshafen\Core\Tests\Support;

use DAMA\DoctrineTestBundle\Doctrine\DBAL\StaticDriver;
use Doctrine\DBAL\Connection;
use LogicException;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\KernelInterface;
use Vereinshafen\Core\Module\InstalledModule;
use Vereinshafen\Core\Module\ModuleAutoloader;
use Vereinshafen\Core\Module\ModuleEntry;
use Vereinshafen\Core\Module\ModuleInterface;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Module\ModuleStateFile;

/**
 * Base of the tests with modules: every test has a data directory of its own,
 * also for the processes it starts, and runs with the test kernel.
 *
 * A kernel keeps the modules it started with: after a switch create a new
 * client (self::ensureKernelShutdown() first) to see the new set.
 *
 * A test that runs a migration of a module carries #[SkipDatabaseRollback];
 * the tables and rows it leaves are then removed here.
 */
abstract class ModuleTestCase extends WebTestCase
{
    private static string $dataDir = '';

    /** @var array<string, array{mixed, mixed}> variable => its value in and before the test */
    private static array $environment = [];

    /** @var list<string>|null cache directories from before the first written package */
    private static ?array $cacheDirs = null;

    protected function setUp(): void
    {
        parent::setUp();

        self::$dataDir = sys_get_temp_dir() . '/vereinshafen-test-' . bin2hex(random_bytes(6));
        (new Filesystem())->mkdir(self::$dataDir);
        self::setEnvironment('VEREINSHAFEN_DATA_DIR', self::$dataDir);
        self::cleanDatabase();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        $filesystem = new Filesystem();
        try {
            self::cleanDatabase();
        } finally {
            foreach (self::$environment as $name => [$server, $env]) {
                unset($_SERVER[$name], $_ENV[$name]);
                if ($server !== null) {
                    $_SERVER[$name] = $server;
                }
                if ($env !== null) {
                    $_ENV[$name] = $env;
                }
            }
            self::$environment = [];
            if (self::$cacheDirs !== null) {
                $filesystem->remove(array_diff(self::cacheDirs(), self::$cacheDirs));
                self::$cacheDirs = null;
            }
            $filesystem->remove(self::$dataDir);
        }
    }

    /** @param array{candidate?: ModuleState, withoutModules?: bool} $options */
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new TestKernel('test', (bool) $_SERVER['APP_DEBUG'], $options['candidate'] ?? null, $options['withoutModules'] ?? false);
    }

    protected static function dataDir(): string
    {
        return self::$dataDir;
    }

    /** Sets an environment variable until the end of the test, also for the processes the test starts. */
    protected static function setEnvironment(string $name, string $value): void
    {
        // A variable listed here came from a .env file, and a child process would load it from there again.
        $dotenv = $_SERVER['SYMFONY_DOTENV_VARS'] ?? $_ENV['SYMFONY_DOTENV_VARS'] ?? null;
        foreach ($dotenv === null ? [$name] : [$name, 'SYMFONY_DOTENV_VARS'] as $changed) {
            self::$environment[$changed] ??= [$_SERVER[$changed] ?? null, $_ENV[$changed] ?? null];
        }
        $_SERVER[$name] = $_ENV[$name] = $value;
        if ($dotenv !== null) {
            $_SERVER['SYMFONY_DOTENV_VARS'] = $_ENV['SYMFONY_DOTENV_VARS'] = implode(',', array_diff(explode(',', $dotenv), [$name]));
        }
    }

    /**
     * Installs exactly these modules, by id, and registers them in modules.json.
     *
     * @param list<string> $on
     * @param list<string> $off
     */
    protected static function install(array $on, array $off = []): ModuleState
    {
        self::setPackages(...$on, ...$off);
        $state = new ModuleState();
        foreach ($on as $id) {
            $state = $state->with(self::entry($id));
        }
        foreach ($off as $id) {
            $state = $state->with(self::entry($id, false));
        }
        self::writeState($state);

        return $state;
    }

    /** The packages that are there, by the id of a module of the tests or the repository; modules.json stays as it is. */
    protected static function setPackages(string ...$ids): void
    {
        $filesystem = new Filesystem();
        $filesystem->remove([self::$dataDir . '/modules', self::$dataDir . '/delivered']);
        $filesystem->mkdir([self::$dataDir . '/modules', self::$dataDir . '/delivered']);
        foreach ($ids as $id) {
            $folder = self::folder($id);
            $parent = str_contains($folder, '/core-modules/') ? '/delivered/' : '/modules/';
            $filesystem->symlink($folder, self::$dataDir . $parent . $id);
        }
    }

    /** The entry of an installed module in modules.json. */
    protected static function entry(string|InstalledModule $module, bool $enabled = true): ModuleEntry
    {
        if (is_string($module)) {
            $folder = self::folder($module);
            $delivered = str_contains($folder, '/core-modules/');
            // The reference is the name of the folder as it is linked into the data directory.
            $link = self::$dataDir . '/modules/' . $module;
            $module = InstalledModule::fromFolder(!$delivered && is_dir($link) ? $link : $folder, $delivered);
        }
        ModuleAutoloader::register($module);
        $manifest = new ($module->manifest)();
        self::assertInstanceOf(ModuleInterface::class, $manifest);

        return new ModuleEntry($manifest->id(), $module->package, $module->manifest, $manifest->bundle(), $manifest->version(), $module->reference(), $enabled, requires: $manifest->requires(), optional: $manifest->optional(), name: $manifest->name(), description: $manifest->description(), folder: $module->folder);
    }

    protected static function readState(): ModuleState
    {
        return self::stateFile()->read();
    }

    /** Writes modules.json; the next kernel starts with it. */
    protected static function writeState(ModuleState $state): void
    {
        self::ensureKernelShutdown();
        self::stateFile()->write($state);
    }

    /**
     * Adds a package written for this test, with any id, to the installed
     * ones, in modules/ or, delivered, in delivered/ of the data directory,
     * with a namespace Composer does not know: healthy and without content unless $files says otherwise. A
     * test may change its files afterwards, for example to repair it, and
     * reads it again with InstalledModule::fromFolder().
     *
     * @param array<string, string> $files        path in the package => content, e.g. of config/services.yaml
     * @param list<string>          $requires
     * @param mixed                 $requiresCore the versions of the application it states to fit, null: it states nothing
     */
    protected static function writePackage(string $id, array $files = [], array $requires = [], bool $delivered = false, mixed $requiresCore = '*'): InstalledModule
    {
        self::$cacheDirs ??= self::cacheDirs();

        // Names used once: a class stays loaded until the last test has run.
        $name = 'Written' . bin2hex(random_bytes(6));
        $namespace = 'Vereinshafen\Fixture\\' . $name;
        $files += [
            'composer.json' => json_encode([
                'name' => 'fixture/' . strtolower($name),
                'type' => 'vereinshafen-module',
                'version' => '1.0.0',
                'autoload' => ['psr-4' => [$namespace . '\\' => 'src/']],
                'extra' => ['vereinshafen' => ['module' => $namespace . '\\' . $name . 'Module'] + ($requiresCore === null ? [] : ['requires-core' => $requiresCore])],
            ], JSON_THROW_ON_ERROR),
            'config/services.yaml' => "services: ~\n",
            sprintf('translations/%s.de.yaml', $id) => "module.name: Testmodul\nmodule.description: Modul eines Tests.\n",
            sprintf('src/%sBundle.php', $name) => sprintf(
                "<?php\n\nnamespace %s;\n\nfinal class %sBundle extends \\Vereinshafen\\Core\\Module\\AbstractModuleBundle\n{\n}\n",
                $namespace,
                $name
            ),
            sprintf('src/%sModule.php', $name) => sprintf(
                <<<'PHP'
                    <?php

                    namespace %1$s;

                    final class %2$sModule extends \Vereinshafen\Core\Tests\Support\FixtureModule
                    {
                        public function id(): string
                        {
                            return %3$s;
                        }

                        public function bundle(): string
                        {
                            return %2$sBundle::class;
                        }

                        public function requires(): array
                        {
                            return %4$s;
                        }
                    }

                    PHP,
                $namespace,
                $name,
                var_export($id, true),
                var_export($requires, true)
            ),
        ];

        $folder = self::$dataDir . ($delivered ? '/delivered/' : '/modules/') . $name;
        foreach ($files as $path => $content) {
            (new Filesystem())->dumpFile($folder . '/' . $path, $content);
        }

        return InstalledModule::fromFolder($folder, $delivered);
    }

    protected static function connection(): Connection
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    /** DATABASE_URL of the database the tests use (with the suffix of the test environment); boots a kernel without modules if none runs. */
    protected static function databaseUrl(): string
    {
        if (!static::$booted) {
            self::bootKernel(['withoutModules' => true]);
        }
        $name = self::connection()->getDatabase();
        $url = $_SERVER['DATABASE_URL'] ?? '';
        self::assertIsString($url);

        return (string) preg_replace('~(://[^/]*)/[^?]*~', '$1/' . $name, $url, 1);
    }

    private static function stateFile(): ModuleStateFile
    {
        return new ModuleStateFile(self::$dataDir . '/modules.json');
    }

    private static function folder(string $id): string
    {
        $projectDir = dirname(__DIR__, 2);
        foreach (['/tests/Fixtures/modules/', '/core-modules/', '/modules/'] as $parent) {
            if (is_dir($projectDir . $parent . $id)) {
                return $projectDir . $parent . $id;
            }
        }

        throw new LogicException(sprintf('There is no module "%s" for the tests.', $id));
    }

    /** @return list<string> */
    private static function cacheDirs(): array
    {
        return glob(dirname(__DIR__, 2) . '/var/cache/test*', GLOB_ONLYDIR) ?: [];
    }

    /**
     * Drops every table that is not the core's and empties those of the core.
     * Only for a test without rollback; the others leave nothing behind.
     */
    private static function cleanDatabase(): void
    {
        if (StaticDriver::isKeepStaticConnections()) {
            return;
        }

        $kernel = self::createKernel(['withoutModules' => true]);
        $kernel->boot();
        try {
            $connection = $kernel->getContainer()->get('database_connection');
            self::assertInstanceOf(Connection::class, $connection);
            // The filter of the application hides the version tables.
            $connection->getConfiguration()->setSchemaAssetsFilter(static fn(): bool => true);
            $schemaManager = $connection->createSchemaManager();

            $references = [];
            foreach ($schemaManager->introspectTables() as $table) {
                $references[$table->getName()] = array_map(static fn($key): string => $key->getForeignTableName(), array_values($table->getForeignKeys()));
            }
            while ($references !== []) {
                // Tables another one refers to come after that one.
                $free = array_filter(
                    array_keys($references),
                    static fn(string $name): bool => !in_array($name, array_merge(...array_values(array_diff_key($references, [$name => true]))), true)
                );
                self::assertNotSame([], $free, 'The tables refer to each other in a circle.');
                foreach ($free as $name) {
                    unset($references[$name]);
                    if (!str_starts_with($name, 'core__')) {
                        $schemaManager->dropTable($name);
                    } elseif ($name !== 'core__migration_versions') {
                        $connection->executeStatement('DELETE FROM ' . $name);
                    }
                }
            }
            $connection->close();
        } finally {
            $kernel->shutdown();
        }
    }
}
