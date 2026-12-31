<?php

namespace Vereinshafen;

use Composer\Autoload\ClassLoader;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait {
        configureContainer as private configureCore;
        registerBundles as private registerCoreBundles;
    }

    // Cache folders of other states are removed when the current one has been in use longer than this.
    private const int OLD_CACHE_SECONDS = 3600;

    /** @var list<array{folder: string, id: string, bundle: string, psr4: array<string, string>}>|null */
    private ?array $modules = null;
    private ?string $stateHash = null;

    public function __construct(string $environment, bool $debug, private readonly string $modulesDirectory)
    {
        parent::__construct($environment, $debug);
    }

    public function boot(): void
    {
        $wasBooted = $this->booted;
        parent::boot();
        if (!$wasBooted) {
            $this->removeOldCacheFolders();
        }
    }

    public function getCacheDir(): string
    {
        $dir = parent::getCacheDir();

        return $dir.'/'.$this->stateHash();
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
            foreach ($module['psr4'] as $prefix => $path) {
                $loader->addPsr4($prefix, $module['folder'].'/'.$path);
            }
        }
        $loader->register();

        foreach ($this->modules() as $module) {
            $bundle = new $module['bundle']();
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
            if (is_dir($module['folder'].'/migrations')) {
                $migrationsPaths[array_key_first($module['psr4']).'Migrations'] = $module['folder'].'/migrations';
            }
            if (is_dir($module['folder'].'/assets')) {
                $assetPaths[$module['folder'].'/assets'] = 'modules/'.$module['id'];
            }
            if (is_dir($module['folder'].'/assets/controllers')) {
                $controllerPaths[] = $module['folder'].'/assets/controllers';
            }
        }
        $container->extension('doctrine_migrations', ['migrations_paths' => $migrationsPaths]);
        $container->extension('framework', ['asset_mapper' => ['paths' => $assetPaths]]);
        $container->extension('stimulus', ['controller_paths' => $controllerPaths]);
    }

    /**
     * @return list<array{folder: string, id: string, bundle: string, psr4: array<string, string>}>
     */
    private function modules(): array
    {
        if (null !== $this->modules) {
            return $this->modules;
        }

        $this->modules = [];
        $enabled = $this->enabledIds();
        $files = glob($this->modulesDirectory.'/*/composer.json');
        foreach (false === $files ? [] : $files as $file) {
            $composer = json_decode((string) file_get_contents($file), true, flags: \JSON_THROW_ON_ERROR);
            $extra = $composer['extra']['vereinshafen'];
            if (\in_array($extra['id'], $enabled, true)) {
                $this->modules[] = [
                    'folder' => \dirname($file),
                    'id' => $extra['id'],
                    'bundle' => $extra['bundle'],
                    'psr4' => $composer['autoload']['psr-4'],
                ];
            }
        }

        return $this->modules;
    }

    /**
     * @return list<string>
     */
    private function enabledIds(): array
    {
        $file = $this->modulesDirectory.'/enabled.json';

        return is_file($file) ? json_decode((string) file_get_contents($file), true, flags: \JSON_THROW_ON_ERROR) : [];
    }

    private function stateHash(): string
    {
        return $this->stateHash ??= $this->computeStateHash();
    }

    private function computeStateHash(): string
    {
        $parts = [is_file($file = $this->modulesDirectory.'/enabled.json') ? (string) file_get_contents($file) : ''];
        $files = [$this->getProjectDir().'/vendor/composer/autoload_classmap.php'];
        foreach ($this->modules() as $module) {
            foreach (Finder::create()->files()->ignoreDotFiles(false)->in($module['folder'])->sortByName() as $moduleFile) {
                $files[] = $moduleFile->getPathname();
            }
        }
        foreach ($files as $path) {
            $parts[] = $path.'|'.filesize($path).'|'.filemtime($path);
        }

        return hash('xxh128', implode("\n", $parts));
    }

    /**
     * The file "current" in var/cache/<env> names the folder in use; its time is
     * when that folder became the current one. Other folders go once that is
     * longer ago than the limit, so a folder that was in use shortly before stays.
     */
    private function removeOldCacheFolders(): void
    {
        $current = $this->getCacheDir();
        $marker = \dirname($current).'/current';
        if (!is_file($marker) || file_get_contents($marker) !== basename($current)) {
            file_put_contents($marker, basename($current));

            return;
        }
        if (filemtime($marker) >= time() - self::OLD_CACHE_SECONDS) {
            return;
        }

        $filesystem = new Filesystem();
        foreach (glob(\dirname($current).'/*', \GLOB_ONLYDIR) ?: [] as $folder) {
            if ($folder !== $current) {
                $filesystem->remove($folder);
            }
        }
    }
}
