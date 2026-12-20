<?php

namespace Vereinshafen\Core\Tests\Module;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Module\InstalledModule;
use Vereinshafen\Core\Module\ModuleCondition;
use Vereinshafen\Core\Module\ModuleIntake;
use Vereinshafen\Core\Module\ModuleManager;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Module\ModuleUpdater;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;
use Vereinshafen\Core\Tests\Support\TestKernel;

final class ModuleFolderTest extends ModuleTestCase
{
    /**
     * Writes the folders of the case and returns them; what the reason has to
     * name, null: the package they share.
     *
     * @return iterable<string, array{callable(): list<string>, string|null}>
     */
    public static function unusedFolders(): iterable
    {
        yield 'copy of a delivered package' => [static function (): array {
            $delivered = self::writePackage('gamma', delivered: true);

            return [$delivered->path, self::copyOf($delivered)];
        }, null];
        yield 'two copies of one package' => [static function (): array {
            $first = self::writePackage('gamma');

            return [$first->path, self::copyOf($first)];
        }, null];
        yield 'no composer.json' => [static fn(): array => [self::copiedFolder('readme.txt', 'Not a module.')], 'composer.json'];
        yield 'invalid JSON' => [static fn(): array => [self::copiedFolder('composer.json', '{"name": "fixture/gamma",')], 'composer.json'];
        yield 'no manifest class' => [
            static fn(): array => [self::copiedFolder('composer.json', '{"name": "fixture/gamma", "type": "vereinshafen-module", "autoload": {"psr-4": {"Gamma\\\\": "src/"}}}')],
            'extra.vereinshafen.module',
        ];
    }

    /** @param callable(): list<string> $write */
    #[Test]
    #[DataProvider('unusedFolders')]
    public function MOD_11_UnusedFoldersAreNamed(callable $write, ?string $cause): void
    {
        self::install(on: ['alpha']);
        $folders = $write();

        $kernel = self::createKernel();
        self::assertInstanceOf(TestKernel::class, $kernel);
        $packages = $kernel->moduleSource()->packages();
        $unused = $kernel->moduleSource()->unused();

        self::assertArrayHasKey('fixture/alpha', $packages);
        $others = array_diff_key($packages, ['fixture/alpha' => true]);
        $core = array_filter($others, static fn($package) => $package->delivered);
        self::assertSame(
            ['fixture/alpha', ...array_keys($core)],
            array_values(array_map(static fn($module) => $module->package, $kernel->registeredModules()->modules)),
        );
        self::assertCount(1 + count($core), $kernel->modules()->loaded());
        if ($cause === null) {
            $used = array_values($others)[0] ?? null;
            self::assertNotNull($used, 'The package is not used.');
            self::assertCount(1, $others);
            $cause = $used->package;
            self::assertContains($used->path, $folders);
            if ($used->delivered) {
                self::assertSame($folders[0], $used->path);
            }
            $folders = array_diff($folders, [$used->path]);
        } else {
            self::assertSame([], $others);
        }
        self::assertSame(array_values(array_map(self::key(...), $folders)), array_keys($unused));
        foreach ($unused as $reason) {
            self::assertStringContainsString($cause, $reason);
        }
    }

    /** @return iterable<string, array{bool, bool}> whether the packages have the same name, whether the copy was there first */
    public static function copiesOfDeliveredModules(): iterable
    {
        yield 'same package, copy first' => [true, true];
        yield 'same package, copy later' => [true, false];
        yield 'same id, copy first' => [false, true];
        yield 'same id, copy later' => [false, false];
    }

    #[Test]
    #[SkipDatabaseRollback]
    #[DataProvider('copiesOfDeliveredModules')]
    public function MOD_11_DeliveredModuleWins(bool $samePackage, bool $copyFirst): void
    {
        $first = self::writePackage('gamma', delivered: !$copyFirst);
        self::writeState((new ModuleState())->with(self::entry($first)));
        $second = self::writePackage('gamma', delivered: $copyFirst);
        if ($samePackage) {
            $second = self::renamePackage($second, $first->package);
        }
        [$copy, $delivered] = $copyFirst ? [$first, $second] : [$second, $first];

        // Delivered modules change only with the application, so they take over in its update.
        if ($copyFirst) {
            self::service(ModuleUpdater::class, ['withoutModules' => true])->update();
        } else {
            self::look();
        }

        $state = self::readState();
        self::assertSame(['gamma'], array_keys($state->modules));
        $entry = $state->modules['gamma'];
        self::assertSame([$delivered->package, $delivered->manifest], [$entry->package, $entry->manifest], 'The copy is used.');
        self::assertTrue($entry->enabled, 'The module is no longer switched on: ' . $entry->faulty);
        self::assertCount(1, $state->rejected, 'The copy is not reported once.');
        self::assertContains(array_key_first($state->rejected), [self::key($copy->path), $copy->package]);
        self::assertStringContainsString($samePackage ? $copy->package : 'gamma', implode(' ', $state->rejected));

        self::ensureKernelShutdown();
        $kernel = self::createKernel();
        self::assertInstanceOf(TestKernel::class, $kernel);
        self::assertSame($delivered->manifest, get_debug_type($kernel->modules()->loaded()['gamma'] ?? null));
    }

    #[Test]
    public function MOD_11_UnfinishedFolderIsReadAgain(): void
    {
        self::install(on: ['alpha']);
        $before = self::look();
        $cacheDir = self::cacheDirFor($before);

        // The manifest is there, a class it needs is not yet. Every reading adds to the file.
        $gamma = self::writePackage('gamma');
        $readings = self::dataDir() . '/readings';
        self::replaceInFile(
            self::manifestFile($gamma),
            "return 'gamma';",
            sprintf("file_put_contents(%s, '.', FILE_APPEND);\n\n        return ModuleId::GAMMA;", var_export($readings, true))
        );

        $state = self::look();
        self::assertEquals($before->modules, $state->modules);
        self::assertSame($cacheDir, self::cacheDirFor($state));
        self::assertCount(1, $state->rejected);
        self::assertContains(array_key_first($state->rejected), [self::key($gamma->path), $gamma->package]);
        self::assertStringContainsString('ModuleId', implode(' ', $state->rejected));
        self::assertEquals($state, self::readState());
        self::assertFileExists($readings, 'The manifest was not read.');
        $read = (string) file_get_contents($readings);

        self::assertEquals($state->rejected, self::look()->rejected);
        self::assertSame($read, file_get_contents($readings), 'The unchanged folder was read again.');

        $namespace = substr($gamma->manifest, 0, (int) strrpos($gamma->manifest, '\\'));
        (new Filesystem())->dumpFile(
            $gamma->path . '/src/ModuleId.php',
            sprintf("<?php\n\nnamespace %s;\n\nfinal class ModuleId\n{\n    public const string GAMMA = 'gamma';\n}\n", $namespace)
        );

        $state = self::look();
        self::assertSame([], $state->rejected);
        self::assertSame($gamma->package, ($state->modules['gamma'] ?? null)?->package);
        self::assertFalse($state->modules['gamma']->enabled);
        self::assertEquals($before->modules['alpha'], $state->modules['alpha']);
        self::assertSame($cacheDir, self::cacheDirFor($state));
    }

    #[Test]
    #[SkipDatabaseRollback]
    public function MOD_11_ReplacedAndRemovedFolders(): void
    {
        $off = self::versionedPackage('gamma');
        $on = self::versionedPackage('delta');
        self::writeState((new ModuleState())->with(self::entry($off, false))->with(self::entry($on)));
        $before = self::look();
        $cacheDir = self::cacheDirFor($before);
        self::assertSame([], self::waiting());

        self::replaceVersion($off);
        self::replaceVersion($on);
        $state = self::look();
        self::assertSame('2.0.0', $state->modules['gamma']->installedVersion);
        self::assertStringStartsWith('2.0.0@', $state->modules['gamma']->reference);
        self::assertFalse($state->modules['gamma']->enabled);
        self::assertEquals($before->modules['delta'], $state->modules['delta'], 'The running module was changed by looking.');
        self::assertSame($cacheDir, self::cacheDirFor($state));
        self::assertSame(['delta'], self::waiting());

        self::switchOn('delta');
        $state = self::readState();
        self::assertSame('2.0.0', $state->modules['delta']->installedVersion);
        self::assertStringStartsWith('2.0.0@', $state->modules['delta']->reference);
        $checked = self::cacheDirFor($state);
        self::assertNotSame($cacheDir, $checked);
        self::assertDirectoryExists($checked, 'The new version was not checked.');
        self::assertSame([], self::waiting());

        $filesystem = new Filesystem();
        $away = self::dataDir() . '/away';
        $filesystem->rename($on->path, $away);
        $state = self::look();
        self::assertTrue($state->modules['delta']->missing);
        self::assertFalse($state->modules['gamma']->missing);

        $filesystem->rename($away, $on->path);
        self::assertEquals($state->modules['delta'], self::look()->modules['delta'], 'Looking alone brought the module on again.');
        self::assertSame(['delta'], self::waiting());

        self::switchOn('delta');
        $delta = self::readState()->modules['delta'];
        self::assertTrue($delta->enabled);
        self::assertFalse($delta->missing);
        self::assertSame([], self::waiting());
    }

    #[Test]
    public function MOD_11_SecondCopyDoesNotReplaceTheFirst(): void
    {
        $on = self::versionedPackage('delta');
        $off = self::versionedPackage('gamma');
        $before = self::takeIn('delta');
        $cacheDir = self::cacheDirFor($before);
        self::writeState($before);
        self::assertFalse(class_exists($on->manifest), 'The first folder is known to this process already, so its class shows nothing.');

        self::copyOf($on, 'A-copy-delta', '2.0.0');
        self::copyOf($off, 'A-copy-gamma', '2.0.0');
        $state = self::look();

        self::assertSame($on->path, self::runningFolder('delta'), 'The second copy runs.');
        self::assertEquals($before->modules, $state->modules);
        self::assertSame($cacheDir, self::cacheDirFor($state));
        $unused = array_keys($state->rejected);
        sort($unused);
        self::assertSame(['modules/A-copy-delta', 'modules/A-copy-gamma'], $unused);
        self::assertSame([], self::waiting());
    }

    /** @return iterable<string, array{callable(InstalledModule): string, callable(): void, string}> moves the module to the folder it returns, takes it over, the version then */
    public static function otherFolders(): iterable
    {
        yield 'second copy, switched on' => [
            static function (InstalledModule $module): string {
                $copy = self::copyOf($module, 'A-copy', '2.0.0');
                (new Filesystem())->remove($module->path);

                return $copy;
            },
            static fn() => self::switchOn('delta'),
            '2.0.0',
        ];
        yield 'renamed, update' => [
            static function (InstalledModule $module): string {
                $renamed = self::dataDir() . '/modules/renamed';
                (new Filesystem())->rename($module->path, $renamed);

                return $renamed;
            },
            static function (): void {
                self::service(ModuleUpdater::class, ['withoutModules' => true])->update();
            },
            '1.0.0',
        ];
    }

    /**
     * @param callable(InstalledModule): string $move
     * @param callable(): void                  $takeOver
     */
    #[Test]
    #[SkipDatabaseRollback]
    #[DataProvider('otherFolders')]
    public function MOD_11_OtherFolderRunsOnlyAfterTakeover(callable $move, callable $takeOver, string $version): void
    {
        $module = self::versionedPackage('delta');
        self::writeState(self::takeIn('delta'));
        $folder = $move($module);

        $delta = self::look()->modules['delta'];
        self::assertNull(self::runningFolder('delta'), 'The other folder runs without a check.');
        self::assertTrue($delta->enabled);
        self::assertTrue($delta->missing);
        self::assertSame(['delta'], self::waiting());

        $takeOver();
        $delta = self::look()->modules['delta'];
        self::assertSame($folder, self::runningFolder('delta'));
        self::assertTrue($delta->enabled);
        self::assertFalse($delta->missing);
        self::assertSame($version, $delta->installedVersion);
        self::assertSame([], self::waiting());
    }

    /** Takes the new folders in and returns the state with this module switched on, without loading its classes here. */
    private static function takeIn(string $id): ModuleState
    {
        $state = self::look();
        self::assertArrayHasKey($id, $state->modules);

        return $state->with($state->modules[$id]->switched(true));
    }

    /** The folder the current application loaded the module from, null: it does not run. */
    private static function runningFolder(string $id): ?string
    {
        self::assertInstanceOf(TestKernel::class, self::$kernel);
        $module = self::$kernel->modules()->loaded()[$id] ?? null;

        return $module === null ? null : dirname((string) (new ReflectionClass($module))->getFileName(), 2);
    }

    /**
     * A service of an application started with the current modules.json.
     *
     * @template T of object
     *
     * @param class-string<T>              $class
     * @param array{withoutModules?: bool} $options
     *
     * @return T
     */
    private static function service(string $class, array $options = []): object
    {
        self::ensureKernelShutdown();
        // A request does not know what an earlier one saw of the files.
        clearstatcache();
        self::bootKernel($options);
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    private static function look(): ModuleState
    {
        return self::service(ModuleIntake::class)->look();
    }

    /** @return list<string> */
    private static function waiting(): array
    {
        return self::service(ModuleIntake::class)->waiting(self::readState());
    }

    private static function switchOn(string $id): void
    {
        $status = self::service(ModuleManager::class)->enable($id);
        self::assertSame(ModuleCondition::On, $status->condition, (string) $status->message);
    }

    private static function cacheDirFor(ModuleState $state): string
    {
        self::assertInstanceOf(TestKernel::class, self::$kernel);

        return self::$kernel->cacheDirFor($state);
    }

    /** The name of a copied folder in the reports. */
    private static function key(string $folder): string
    {
        return 'modules/' . basename($folder);
    }

    /** A folder in the modules directory with one file. */
    private static function copiedFolder(string $file, string $content): string
    {
        $folder = self::dataDir() . '/modules/gamma';
        (new Filesystem())->dumpFile($folder . '/' . $file, $content);

        return $folder;
    }

    /** @param string|null $version takes the place of the 1.0.0 of a versionedPackage() */
    private static function copyOf(InstalledModule $module, string $name = 'second', ?string $version = null): string
    {
        $folder = self::dataDir() . '/modules/' . $name;
        (new Filesystem())->mirror($module->path, $folder);
        if ($version !== null) {
            $copy = InstalledModule::fromFolder($folder);
            foreach ([$folder . '/composer.json', self::manifestFile($copy)] as $file) {
                self::replaceInFile($file, '1.0.0', $version);
            }
        }

        return $folder;
    }

    private static function renamePackage(InstalledModule $module, string $package): InstalledModule
    {
        $file = $module->path . '/composer.json';
        /** @var array<string, mixed> $composer */
        $composer = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        (new Filesystem())->dumpFile($file, json_encode(['name' => $package] + $composer, JSON_THROW_ON_ERROR));

        return InstalledModule::fromFolder($module->path, $module->delivered);
    }

    private static function manifestFile(InstalledModule $module): string
    {
        return $module->path . '/src/' . substr((string) strrchr($module->manifest, '\\'), 1) . '.php';
    }

    /** A module that names its version 1.0.0 in its manifest as well. */
    private static function versionedPackage(string $id): InstalledModule
    {
        $module = self::writePackage($id);
        self::replaceInFile(
            self::manifestFile($module),
            '    public function id(): string',
            "    public function version(): string\n    {\n        return '1.0.0';\n    }\n\n    public function id(): string"
        );

        return InstalledModule::fromFolder($module->path);
    }

    /** Puts version 2.0.0 in the place of 1.0.0: files of the same size and, as from an archive, with the same modification time. */
    private static function replaceVersion(InstalledModule $module): void
    {
        foreach ([$module->path . '/composer.json', self::manifestFile($module)] as $file) {
            clearstatcache();
            $modified = (int) filemtime($file);
            // PHP tells the time of a change only in seconds.
            $changed = (int) filectime($file);
            $deadline = microtime(true) + 5;
            while (time() <= $changed) {
                self::assertLessThan($deadline, microtime(true), 'The clock does not pass the time of the last change.');
                usleep(20_000);
            }
            self::replaceInFile($file, '1.0.0', '2.0.0');
            touch($file, $modified);
        }
    }

    private static function replaceInFile(string $file, string $search, string $replace): void
    {
        $content = (string) file_get_contents($file);
        self::assertStringContainsString($search, $content);
        (new Filesystem())->dumpFile($file, str_replace($search, $replace, $content));
    }
}
