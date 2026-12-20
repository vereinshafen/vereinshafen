<?php

namespace Vereinshafen\Core\Tests\Module;

use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Vereinshafen\Core\Module\InstalledModule;
use Vereinshafen\Core\Module\ModuleCondition;
use Vereinshafen\Core\Module\ModuleManager;
use Vereinshafen\Core\Module\ModuleProcess;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;

/**
 * Copied modules with a vendor folder of their own. Libraries have names used
 * once, because a class or function stays loaded until the last test has run;
 * a library that ends PHP is only ever loaded by the process of the start check.
 *
 * @phpstan-type Library array{namespace: string, classes?: array<string, string>, functions?: string}
 */
final class ModuleLibrariesTest extends ModuleTestCase
{
    private const string OPTIONS_RESOLVER = 'Symfony\Component\OptionsResolver';

    /** @return iterable<string, array{string}> */
    public static function situations(): iterable
    {
        yield 'on' => ['on'];
        yield 'off' => ['off'];
        yield 'faulty' => ['faulty'];
        yield 'safe mode' => ['safe mode'];
        yield 'without modules' => ['without modules'];
    }

    #[Test]
    #[DataProvider('situations')]
    public function MOD_12_OwnLibrariesOnlyWhenRunning(string $situation): void
    {
        [$package, $library, $class, $function] = self::ownLibrary();
        $module = self::writePackage('printer', ['config/services.yaml' => self::services(['printer.pdf' => $class])]);
        self::writeVendor($module, [$package => $library]);

        $entry = self::entry($module, $situation !== 'off');
        self::writeState((new ModuleState())->with($situation === 'faulty' ? $entry->asFaulty('It does not start.') : $entry));
        if ($situation === 'safe mode') {
            self::setEnvironment('VEREINSHAFEN_SAFE_MODE', '1');
        }
        $kernel = self::bootKernel(['withoutModules' => $situation === 'without modules']);

        if ($situation === 'on') {
            $pdf = $kernel->getContainer()->get('printer.pdf');
            self::assertSame($class, $pdf::class);
            $make = [$pdf, 'make'];
            self::assertIsCallable($make);
            self::assertSame('made by the library', $make());
        } else {
            self::assertFalse(function_exists($function), 'A file of the library was run.');
            self::assertFalse(class_exists($class), 'A class of the library can be loaded.');
        }
    }

    #[Test]
    public function MOD_12_ApplicationVersionWins(): void
    {
        // A class of the application that nothing in the tests loads, so the order of the class loaders decides.
        $shared = self::OPTIONS_RESOLVER . '\Debug\OptionsResolverIntrospector';
        self::assertFalse(class_exists($shared, false), 'Choose a class that is not loaded yet.');

        [$package, $library, $class] = self::ownLibrary();
        $module = self::writePackage('printer');
        self::writeVendor($module, [
            $package => $library,
            'symfony/options-resolver' => [
                'namespace' => self::OPTIONS_RESOLVER,
                'classes' => ['Debug\OptionsResolverIntrospector' => '', 'OnlyInModuleCopy' => ''],
            ],
        ]);
        self::writeState((new ModuleState())->with(self::entry($module)));
        self::bootKernel();

        self::assertTrue(class_exists($class), 'The libraries of the module are not there.');
        self::assertTrue(class_exists($shared));
        self::assertSame(
            realpath(dirname(__DIR__, 2) . '/vendor/symfony/options-resolver/Debug/OptionsResolverIntrospector.php'),
            realpath((string) (new ReflectionClass($shared))->getFileName())
        );
        self::assertFalse(class_exists(self::OPTIONS_RESOLVER . '\OnlyInModuleCopy'), 'The library is mixed from two versions.');
    }

    #[Test]
    public function MOD_12_TwoModulesBringTheSameLibrary(): void
    {
        [$package, $library, $class] = self::ownLibrary();
        $state = new ModuleState();
        foreach (['printer', 'mailer'] as $id) {
            $module = self::writePackage($id, ['config/services.yaml' => self::services([$id . '.pdf' => $class])]);
            self::writeVendor($module, [$package => $library]);
            $state = $state->with(self::entry($module));
        }

        // First in a process of its own: a function defined twice would end this one.
        self::bootKernel(['withoutModules' => true]);
        $process = self::getContainer()->get(ModuleProcess::class);
        self::assertInstanceOf(ModuleProcess::class, $process);
        $process->check($state);

        self::writeState($state);
        $container = self::bootKernel()->getContainer();
        foreach (['printer', 'mailer'] as $id) {
            $make = [$container->get($id . '.pdf'), 'make'];
            self::assertIsCallable($make);
            self::assertSame('made by the library', $make());
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function unfitLibraries(): iterable
    {
        yield 'class the version of the application lacks' => ['missing class', self::OPTIONS_RESOLVER . '\OnlyInNewerVersion'];
        yield 'function defined again' => ['function again', 'trigger_deprecation'];
        yield 'files entry throws' => ['throwing file', 'the library broke'];
    }

    #[Test]
    #[DataProvider('unfitLibraries')]
    #[SkipDatabaseRollback]
    public function MOD_12_UnfitLibraryMakesFaulty(string $problem, string $cause): void
    {
        $state = self::install(on: ['alpha']);
        $module = self::writePackage('printer');
        [$package, $library, $class] = self::ownLibrary();
        if ($problem === 'missing class') {
            $namespace = rtrim((string) array_key_first($module->autoload), '\\');
            // The module's own library comes first: that one has to be found.
            $report = self::phpClass($namespace, 'Report', sprintf('public function __construct(\%s $pdf, \%s $options) {}', $class, $cause));
            (new Filesystem())->dumpFile($module->path . '/src/Report.php', $report);
            (new Filesystem())->dumpFile(
                $module->path . '/config/services.yaml',
                self::services([$class => $class, 'printer.report' => $namespace . '\Report'])
            );
            self::writeVendor($module, [
                $package => $library,
                'symfony/options-resolver' => ['namespace' => self::OPTIONS_RESOLVER, 'classes' => ['OnlyInNewerVersion' => '']],
            ]);
        } else {
            $library['functions'] = $problem === 'throwing file'
                ? "<?php\n\nthrow new RuntimeException('the library broke');\n"
                : "<?php\n\nfunction trigger_deprecation(): void {}\n";
            self::writeVendor($module, [$package => $library]);
        }
        self::writeState($state->with(self::entry($module, false)));

        $manager = self::getContainer()->get(ModuleManager::class);
        self::assertInstanceOf(ModuleManager::class, $manager);
        $status = $manager->enable('printer');

        self::assertSame(ModuleCondition::Faulty, $status->condition);
        self::assertStringContainsString($cause, (string) $status->message);
        $after = self::readState();
        self::assertFalse($after->modules['printer']->enabled);
        self::assertStringContainsString($cause, (string) $after->modules['printer']->faulty);
        self::assertEquals($state->modules['alpha'], $after->modules['alpha']);
    }

    /**
     * A library the application does not have: a class whose make() calls a function from a `files` entry.
     *
     * @return array{string, Library, string, string} package, library, class, function
     */
    private static function ownLibrary(): array
    {
        $name = 'pdf' . bin2hex(random_bytes(6));
        $namespace = 'Acme\\' . ucfirst($name);
        $function = 'acme_' . $name;

        return [
            'acme/' . $name,
            [
                'namespace' => $namespace,
                'classes' => ['Pdf' => sprintf('public function make(): string { return \%s(); }', $function)],
                'functions' => sprintf("<?php\n\nfunction %s(): string\n{\n    return 'made by the library';\n}\n", $function),
            ],
            $namespace . '\Pdf',
            $function,
        ];
    }

    /** @param array<string, string> $classes service => class */
    private static function services(array $classes): string
    {
        $yaml = "services:\n";
        foreach ($classes as $service => $class) {
            $yaml .= sprintf("    %s: { class: %s, public: true, autowire: true }\n", $service, $class);
        }

        return $yaml;
    }

    private static function phpClass(string $namespace, string $name, string $body): string
    {
        return sprintf("<?php\n\nnamespace %s;\n\nfinal class %s\n{\n    %s\n}\n", $namespace, $name, $body);
    }

    /**
     * Writes the vendor folder of a module as `composer install --no-dev --optimize-autoloader` leaves it, as far
     * as it describes the libraries.
     *
     * @param array<string, Library> $libraries by package name
     */
    private static function writeVendor(InstalledModule $module, array $libraries): void
    {
        $filesystem = new Filesystem();
        $vendor = $module->path . '/vendor';
        $package = static fn(string $name, string $type, string $path): string => sprintf(
            "array('name' => %s, 'pretty_version' => '1.0.0', 'version' => '1.0.0.0', 'reference' => null, 'type' => '%s',"
            . " 'install_path' => __DIR__ . '%s', 'aliases' => array(), 'dev_requirement' => false)",
            var_export($name, true),
            $type,
            $path
        );

        // Composer lists the module itself too, as the root and among the packages.
        $root = $package($module->package, 'vereinshafen-module', '/../../');
        $versions = [$module->package => $root];
        $psr4 = [];
        foreach ($module->autoload as $prefix => $folders) {
            $psr4[$prefix] = 'array(' . implode(', ', array_map(
                static fn(string $folder): string => sprintf("\$baseDir . '/%s'", Path::makeRelative($folder, $module->path)),
                $folders
            )) . ')';
        }
        $classmap = [];
        $files = [];
        foreach ($libraries as $name => $library) {
            $versions[$name] = $package($name, 'library', '/../' . $name);
            $psr4[$library['namespace'] . '\\'] = sprintf("array(\$vendorDir . '/%s')", $name);
            foreach ($library['classes'] ?? [] as $class => $body) {
                $path = $name . '/' . str_replace('\\', '/', $class) . '.php';
                $full = $library['namespace'] . '\\' . $class;
                $separator = (int) strrpos($full, '\\');
                $filesystem->dumpFile($vendor . '/' . $path, self::phpClass(substr($full, 0, $separator), substr($full, $separator + 1), $body));
            }
            if (isset($library['functions'])) {
                $filesystem->dumpFile($vendor . '/' . $name . '/functions.php', $library['functions']);
                $files[hash('md5', $name . ':functions.php')] = sprintf("\$vendorDir . '/%s/functions.php'", $name);
            }
        }

        $filesystem->dumpFile($vendor . '/composer/installed.php', sprintf("<?php return array('root' => %s, 'versions' => %s);\n", $root, self::phpArray($versions)));
        // Without `files` entries Composer writes no autoload_files.php.
        $maps = ['psr4' => $psr4, 'namespaces' => [], 'classmap' => $classmap] + ($files === [] ? [] : ['files' => $files]);
        foreach ($maps as $map => $entries) {
            $filesystem->dumpFile(
                $vendor . '/composer/autoload_' . $map . '.php',
                "<?php\n\n\$vendorDir = dirname(__DIR__);\n\$baseDir = dirname(\$vendorDir);\n\nreturn " . self::phpArray($entries) . ";\n"
            );
        }
    }

    /** @param array<string, string> $entries key => PHP expression */
    private static function phpArray(array $entries): string
    {
        $php = "array(\n";
        foreach ($entries as $key => $expression) {
            $php .= sprintf("    %s => %s,\n", var_export($key, true), $expression);
        }

        return $php . ')';
    }
}
