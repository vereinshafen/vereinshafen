<?php

namespace Vereinshafen;

use Composer\Autoload\ClassLoader;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Finder\Finder;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Vereinshafen\Module\InstalledModule;
use Vereinshafen\Module\ModuleReader;

class Kernel extends BaseKernel
{
    use MicroKernelTrait {
        configureContainer as private configureCore;
        registerBundles as private registerCoreBundles;
    }

    /** @var list<InstalledModule>|null */
    private ?array $modules = null;
    private ?string $stateHash = null;

    public function __construct(string $environment, bool $debug, private readonly string $modulesDirectory)
    {
        parent::__construct($environment, $debug);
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
            $bundle = new $module->bundle();
            assert($bundle instanceof BundleInterface);
            yield $bundle;
        }
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $this->configureCore($container);

        $migrationsPaths = [];
        $assetPaths = [];
        $controllerPaths = [];
        foreach ($this->modules() as $module) {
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
     * @return list<InstalledModule>
     */
    private function modules(): array
    {
        return $this->modules ??= array_values(array_filter(
            new ModuleReader($this->modulesDirectory)->modules(),
            static fn (InstalledModule $module): bool => $module->enabled
        ));
    }

    private function stateHash(): string
    {
        return $this->stateHash ??= $this->computeStateHash();
    }

    private function computeStateHash(): string
    {
        $parts = [is_file($file = $this->modulesDirectory . '/enabled.json') ? (string) file_get_contents($file) : ''];
        $files = [$this->getProjectDir() . '/vendor/composer/autoload_classmap.php'];
        foreach ($this->modules() as $module) {
            $moduleFiles = Finder::create()
                ->files()
                ->ignoreDotFiles(false)
                ->in($module->folder)
                ->sortByName();
            foreach ($moduleFiles as $moduleFile) {
                $files[] = $moduleFile->getPathname();
            }
        }
        foreach ($files as $path) {
            $parts[] = $path . '|' . filesize($path) . '|' . filemtime($path);
        }

        return hash('xxh128', implode("\n", $parts));
    }
}
