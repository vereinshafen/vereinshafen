<?php

namespace Vereinshafen\Core\Tests\Support;

use DAMA\DoctrineTestBundle\Doctrine\DBAL\StaticDriver;
use Doctrine\DBAL\Connection;
use FilesystemIterator;
use LogicException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\KernelInterface;
use Vereinshafen\Core\Module\InstalledModule;
use Vereinshafen\Core\Module\ModuleAutoloader;
use Vereinshafen\Core\Module\ModuleEntry;
use Vereinshafen\Core\Module\ModuleInterface;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Module\ModuleStateFile;
use ZipArchive;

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
        (new Filesystem())->mkdir([self::$dataDir, self::outsideDir()]);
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
                if ($name === 'SYMFONY_DOTENV_VARS' && $server !== null) {
                    putenv($name . '=' . $server);
                }
            }
            self::$environment = [];
            if (self::$cacheDirs !== null) {
                $filesystem->remove(array_diff(self::cacheDirs(), self::$cacheDirs));
                self::$cacheDirs = null;
            }
            $filesystem->remove([self::$dataDir, self::outsideDir()]);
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

    /** A folder of the test outside the data directory, for files it prepares (archives, copies); removed after the test. */
    protected static function outsideDir(): string
    {
        return self::$dataDir . '-outside';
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
            putenv('SYMFONY_DOTENV_VARS=' . $_SERVER['SYMFONY_DOTENV_VARS']);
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

    /**
     * A module with the page /<id>, which answers "<id> <version>", and whose
     * manifest reports the version itself (const VERSION, also in
     * composer.json). Its classes are not loaded here: store it with
     * storedEntry(), so that a new version can still be loaded in this process.
     *
     * @param array<string, string> $files path in the package => content
     */
    protected static function moduleWithPage(string $id, string $version = '1.0.0', array $files = []): InstalledModule
    {
        $module = self::writePackage($id, $files + [sprintf('translations/%s.de.yaml', $id) => sprintf("module.name: %s\nmodule.description: Modul eines Tests.\n", ucfirst($id) . 'modul')]);
        $namespace = substr($module->manifest, 0, (int) strrpos($module->manifest, '\\'));
        $class = substr($module->manifest, (int) strrpos($module->manifest, '\\') + 1);
        $filesystem = new Filesystem();
        $filesystem->dumpFile($module->path . '/config/routes.yaml', "page:\n    resource: ../src/PageController.php\n    type: attribute\n");
        $filesystem->dumpFile($module->path . '/config/services.yaml', sprintf(
            "services:\n    _defaults:\n        autowire: true\n        autoconfigure: true\n\n    %s\\PageController: ~\n",
            $namespace
        ));
        $filesystem->dumpFile($module->path . '/src/PageController.php', sprintf(
            <<<'PHP'
                <?php

                namespace %1$s;

                final class PageController extends \Symfony\Bundle\FrameworkBundle\Controller\AbstractController
                {
                    #[\Symfony\Component\Routing\Attribute\Route('', name: %2$s, methods: ['GET'])]
                    public function index(): \Symfony\Component\HttpFoundation\Response
                    {
                        return new \Symfony\Component\HttpFoundation\Response(%3$s . ' ' . %4$s::VERSION);
                    }
                }

                PHP,
            $namespace,
            var_export($id . '_page', true),
            var_export($id, true),
            $class
        ));
        $manifest = self::manifestFileOf($module);
        $content = (string) file_get_contents($manifest);
        $content = str_replace(
            '    public function id(): string',
            "    public const string VERSION = '1.0.0';\n\n    public function version(): string\n    {\n        return self::VERSION;\n    }\n\n    public function id(): string",
            $content
        );
        $filesystem->dumpFile($manifest, $content);

        return self::newModuleVersion(InstalledModule::fromFolder($module->path), $version);
    }

    /**
     * Puts another version in the place of the module's one: in its manifest
     * and, unless $codeOnly, in its composer.json; then writes $files.
     *
     * @param array<string, string> $files path in the package => content
     */
    protected static function newModuleVersion(InstalledModule $module, string $version, array $files = [], bool $codeOnly = false): InstalledModule
    {
        $filesystem = new Filesystem();
        $manifest = self::manifestFileOf($module);
        $content = (string) preg_replace("~const string VERSION = '[^']*';~", sprintf("const string VERSION = '%s';", $version), (string) file_get_contents($manifest), 1, $count);
        self::assertSame(1, $count, 'The manifest does not report its version itself.');
        $filesystem->dumpFile($manifest, $content);
        if (!$codeOnly) {
            /** @var array<string, mixed> $composer */
            $composer = json_decode((string) file_get_contents($module->path . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);
            $filesystem->dumpFile($module->path . '/composer.json', json_encode(['version' => $version] + $composer, JSON_THROW_ON_ERROR));
        }
        foreach ($files as $path => $file) {
            $filesystem->dumpFile($module->path . '/' . $path, $file);
        }
        clearstatcache();

        return InstalledModule::fromFolder($module->path);
    }

    /**
     * A migration of the module that creates the table <id>__item, as a file of the package.
     *
     * @return array<string, string> path => content
     */
    protected static function itemMigration(InstalledModule $module, string $id): array
    {
        $namespace = substr($module->manifest, 0, (int) strrpos($module->manifest, '\\'));

        return ['migrations/Version20261221000000.php' => sprintf(
            <<<'PHP'
                <?php

                namespace %s\Migrations;

                final class Version20261221000000 extends \Vereinshafen\Core\Schema\AbstractOwnedMigration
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

                PHP,
            $namespace,
            $id
        )];
    }

    /** The entry of a module of moduleWithPage() as taken over in $version, written without loading its classes. */
    protected static function storedEntry(InstalledModule $module, string $id, string $version = '1.0.0', bool $enabled = true): ModuleEntry
    {
        $bundle = substr($module->manifest, 0, -strlen('Module')) . 'Bundle';

        return new ModuleEntry($id, $module->package, $module->manifest, $bundle, $version, $module->reference(), $enabled, name: 'module.name', description: 'module.description', folder: $module->folder);
    }

    /** A copy of the package's folder outside the data directory, e.g. to make a new version of it there. */
    protected static function copyOutside(InstalledModule $module): InstalledModule
    {
        $copy = self::outsideDir() . '/' . basename($module->path) . '-' . bin2hex(random_bytes(4));
        (new Filesystem())->mirror($module->path, $copy);

        return InstalledModule::fromFolder($copy);
    }

    /**
     * The files of a package as entries of an archive, under $topFolder (empty: at the root of the archive), and
     * removes the package's folder, so that only the archive holds it.
     *
     * @return array<string, string> entry name => content
     */
    protected static function takeOutPackage(InstalledModule $module, string $topFolder = ''): array
    {
        $prefix = $topFolder === '' ? '' : rtrim($topFolder, '/') . '/';
        $entries = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($module->path, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            self::assertInstanceOf(SplFileInfo::class, $file);
            $entries[$prefix . substr($file->getPathname(), strlen($module->path) + 1)] = (string) file_get_contents($file->getPathname());
        }
        ksort($entries);
        (new Filesystem())->remove($module->path);

        return $entries;
    }

    /**
     * A ZIP archive outside the data directory with these entries, and a folder entry for every folder they lie
     * in, as zip tools write it (also the release of a module); returns its path.
     *
     * @param array<string, string> $entries entry name => content
     */
    protected static function moduleZip(array $entries): string
    {
        $path = self::outsideDir() . '/module-' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new ZipArchive();
        self::assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL));
        $folders = [];
        foreach (array_keys($entries) as $name) {
            for ($folder = dirname($name); !in_array($folder, ['.', '/', ''], true) && !str_contains($folder, '..'); $folder = dirname($folder)) {
                $folders[$folder] = true;
            }
        }
        ksort($folders);
        foreach (array_keys($folders) as $folder) {
            $zip->addEmptyDir($folder);
        }
        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }
        self::assertTrue($zip->close());

        return $path;
    }

    protected static function manifestFileOf(InstalledModule $module): string
    {
        return $module->path . '/src/' . substr((string) strrchr($module->manifest, '\\'), 1) . '.php';
    }

    /** The queue of the take-over: while it names a module, the module is held. */
    protected static function takeOverQueue(): string
    {
        return self::$dataDir . '/run/takeover-modules.json';
    }

    /**
     * Waits until the condition holds for modules.json as it is then, and returns that state.
     *
     * @param callable(ModuleState): bool $condition
     */
    protected static function waitForState(callable $condition, string $what, float $seconds = 60.0): ModuleState
    {
        $deadline = microtime(true) + $seconds;
        while (true) {
            clearstatcache();
            $state = self::readState();
            if ($condition($state)) {
                return $state;
            }
            if (microtime(true) > $deadline) {
                self::fail(sprintf('Not within %d seconds: %s. modules.json: %s', $seconds, $what, json_encode($state->modules)));
            }
            usleep(100_000);
        }
    }

    /** Waits until no take-over is queued any more, so that no run outlives the test. */
    protected static function waitForTakeOverEnd(float $seconds = 60.0): void
    {
        self::waitForState(static fn(): bool => !is_file(self::takeOverQueue()), 'the take-over ends', $seconds);
    }

    /**
     * Subject and body of every queued mail to the administrator of AdminFixture, oldest first.
     *
     * @return list<string>
     */
    protected static function administratorMails(): array
    {
        $mails = self::connection()->fetchAllNumeric(
            'SELECT subject, body FROM core__mail_message WHERE LOWER(recipient) LIKE ? ORDER BY id',
            ['%' . strtolower(AdminFixture::EMAIL) . '%'],
        );

        return array_map(static fn(array $mail): string => $mail[0] . "\n" . $mail[1], $mails);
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
