<?php

namespace Vereinshafen;

use Composer\Autoload\ClassLoader;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Vereinshafen\Module\Model\InstalledModule;
use Vereinshafen\Module\ModuleReader;

class Kernel extends BaseKernel
{
    use MicroKernelTrait {
        configureContainer as private configureCore;
        registerBundles as private registerCoreBundles;
    }

    /**
     * The version modules state in their composer.json under extra.vereinshafen.require
     * (not under require "vereinshafen/vereinshafen").
     * Not Symfony's Kernel::VERSION.
     */
    public const string VEREINSHAFEN_VERSION = '0.1.0';

    /** @var list<InstalledModule>|null */
    private ?array $modules = null;
    private ?string $stateHash = null;

    /**
     * @param string $modulesDirectory only the tests pass a folder of their own
     * @param bool   $loadModules      false: no module bundle, class, route, migration or asset is registered
     *                                 (bin/console for app:module:disable)
     */
    public function __construct(
        string $environment,
        bool $debug,
        private readonly string $modulesDirectory = __DIR__ . '/../modules',
        private readonly bool $loadModules = true
    ) {
        parent::__construct($environment, $debug);
    }

    /**
     * A kernel that boots again (the test client does so for every request) reads the modules again.
     */
    public function shutdown(): void
    {
        parent::shutdown();
        $this->modules = null;
        $this->stateHash = null;
    }

    public function getCacheDir(): string
    {
        $dir = parent::getCacheDir();

        return $dir . '/' . $this->stateHash();
    }

    /**
     * @return iterable<BundleInterface>
     */
    public function registerBundles(): iterable
    {
        foreach ($this->registerCoreBundles() as $bundle) {
            assert($bundle instanceof BundleInterface);
            yield $bundle;
        }

        $loader = new ClassLoader();
        foreach ($this->modules() as $module) {
            foreach ($module->psr4 as $prefix => $path) {
                $loader->addPsr4($prefix, $module->folder . '/' . $path);
            }
        }
        $loader->register();

        foreach ($this->modules() as $module) {
            $autoload = $module->folder . '/vendor/autoload.php';
            if (!is_file($autoload)) {
                continue;
            }
            // Not require_once: that returns the loader only the first time.
            // Composer registers its loader first; at the end the classes of the core and the modules win.
            $packages = require $autoload;
            if ($packages instanceof ClassLoader) {
                $packages->unregister();
                $packages->register();
            }
        }

        foreach ($this->modules() as $module) {
            $bundle = new $module->bundle();
            assert($bundle instanceof BundleInterface);
            yield $bundle;
        }
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $this->configureCore($container);

        $container->parameters()->set('vereinshafen.modules_directory', $this->modulesDirectory);

        $migrationsPaths = [];
        $assetPaths = [];
        $controllerPaths = [];
        foreach ($this->modules() as $module) {
            $this->loadServices($container, $module);
            if (is_dir($module->folder . '/migrations')) {
                $migrationsPaths[array_key_first($module->psr4) . 'Migrations'] = $module->folder . '/migrations';
            }
            if (is_dir($module->folder . '/assets')) {
                $assetPaths[$module->folder . '/assets'] = 'modules/' . $module->id;
            }
            if (is_dir($module->folder . '/assets/controllers')) {
                $controllerPaths[] = $module->folder . '/assets/controllers';
            }
        }
        $container->extension('doctrine_migrations', ['migrations_paths' => $migrationsPaths]);
        $container->extension('framework', ['asset_mapper' => ['paths' => $assetPaths]]);
        $container->extension('stimulus', ['controller_paths' => $controllerPaths]);
    }

    /**
     * Loads the classes of a module as services, then its own config/services.yaml, whose entries win.
     */
    private function loadServices(ContainerConfigurator $container, InstalledModule $module): void
    {
        $services = $container->services()->defaults()->autowire()->autoconfigure();
        foreach ($module->psr4 as $prefix => $path) {
            $folder = $module->folder . '/' . rtrim($path, '/');
            $services->load($prefix, $folder . '/')
                ->exclude([$folder . '/{Entity,Model}/', $folder . '/*/{Entity,Model}/']);
        }
        if (is_file($module->folder . '/config/services.yaml')) {
            $container->import($module->folder . '/config/services.yaml');
        }
    }

    /**
     * @return list<InstalledModule>
     */
    private function modules(): array
    {
        if (!$this->loadModules) {
            return [];
        }

        return $this->modules ??= array_values(array_filter(
            new ModuleReader($this->modulesDirectory)->modules(),
            static fn (InstalledModule $module): bool => $module->enabled && $module->unfit === null
        ));
    }

    private function stateHash(): string
    {
        return $this->stateHash ??= $this->computeStateHash();
    }

    private function computeStateHash(): string
    {
        $parts = [$this->modulesDirectory, $this->loadModules ? 'modules' : 'no modules'];
        $enabledFile = $this->modulesDirectory . '/enabled.json';
        $parts[] = is_file($enabledFile) ? (string) file_get_contents($enabledFile) : '';
        $files = [$this->getProjectDir() . '/vendor/composer/autoload_classmap.php'];
        foreach ($this->modules() as $module) {
            $moduleFiles = Finder::create()
                ->files()
                ->ignoreDotFiles(false)
                ->in($module->folder)
                ->filter(
                    static fn (SplFileInfo $file): bool => !$file->isDir() || $file->getRelativePathname() !== 'vendor',
                    true
                )
                ->sortByName();
            foreach ($moduleFiles as $moduleFile) {
                $files[] = $moduleFile->getPathname();
            }
            $installed = $module->folder . '/vendor/composer/installed.json';
            if (is_file($installed)) {
                $files[] = $installed;
            }
        }
        foreach ($files as $path) {
            $parts[] = $path . '|' . filesize($path) . '|' . filemtime($path);
        }

        return hash('xxh128', implode("\n", $parts));
    }
}
