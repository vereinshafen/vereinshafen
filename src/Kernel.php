<?php

namespace Vereinshafen\Core;

use Composer\InstalledVersions;
use ReflectionClass;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Throwable;
use UnitEnum;
use Vereinshafen\Core\Environment\DataDirectory;
use Vereinshafen\Core\Environment\EnvironmentCheck;
use Vereinshafen\Core\Environment\Setting;
use Vereinshafen\Core\Mail\DefaultMailTransportPass;
use Vereinshafen\Core\Module\CoreModuleBrokenException;
use Vereinshafen\Core\Module\CoreModules;
use Vereinshafen\Core\Module\FolderModuleSource;
use Vereinshafen\Core\Module\InstalledModule;
use Vereinshafen\Core\Module\ModuleAutoloader;
use Vereinshafen\Core\Module\ModuleHold;
use Vereinshafen\Core\Module\ModuleRoutingPass;
use Vereinshafen\Core\Module\ModuleSet;
use Vereinshafen\Core\Module\ModuleSourceInterface;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Module\ModuleStateFile;
use Vereinshafen\Core\Security\ForeignAccountProviderPass;
use Vereinshafen\Core\Validation\QuietValidatorTranslatorPass;

class Kernel extends BaseKernel
{
    use MicroKernelTrait {
        registerBundles as private frameworkBundles;
        getKernelParameters as private coreKernelParameters;
        getCacheDir as private coreCacheDir;
        getBuildDir as private coreBuildDir;
        configureRoutes as private coreRoutes;
    }

    private ?ModuleState $effective = null;
    private ?ModuleSet $modules = null;
    private ?ModuleSourceInterface $source = null;

    /** @var list<string> */
    private array $held = [];

    /**
     * @param ModuleState|null $candidate      replaces modules.json (the trial of a module set) and wins over safe mode
     * @param bool             $withoutModules starts bare, for the commands that manage modules
     * @param string[]|null    $onlyCore       packages of the core modules forced on, in the trial of single ones; null: all
     */
    public function __construct(string $environment, bool $debug, private readonly ?ModuleState $candidate = null, private readonly bool $withoutModules = false, private readonly ?array $onlyCore = null)
    {
        // Doctrine reads stored times (always UTC) in PHP's default zone, so a php.ini with another zone shifts them.
        date_default_timezone_set('UTC');
        parent::__construct($environment, $debug);

        $this->registerLoaders();
    }

    /** Before any class of a module is asked for: the folders of the registered modules, the running ones first. */
    private function registerLoaders(): void
    {
        try {
            $state = $this->candidate ?? $this->moduleStateFile()->read();
        } catch (Throwable) {
            // An unreadable modules.json is reported where it is used.
            return;
        }
        $packages = $this->moduleSource()->packages($state);
        if (!$this->withoutModules) {
            try {
                $state = CoreModules::forceOn($state, $this->forcedPackages($packages));
            } catch (CoreModuleBrokenException) {
                // Reported when the kernel boots.
            }
        }
        $running = [];
        $others = [];
        $missing = [];
        foreach ($state->modules as $entry) {
            // A module whose recorded folder is not the one found does not run from the other one.
            if ($entry->livesIn($packages[$entry->package] ?? null)) {
                $missing[$entry->package] = $entry->missing;
                if ($entry->enabled && $entry->faulty === null) {
                    $running[] = $packages[$entry->package];
                } else {
                    $others[] = $packages[$entry->package];
                }
            }
        }
        ModuleAutoloader::register(...$running, ...$others);
        if ($this->withoutModules || ($this->candidate === null && $this->isSafeMode())) {
            return;
        }
        $heldPackages = [];
        foreach ($this->candidate !== null ? [] : $state->modules as $entry) {
            $package = $packages[$entry->package] ?? null;
            if ($entry->enabled && $entry->faulty === null && !$entry->missing && $package?->delivered !== true && ModuleHold::reason($entry, $package, $this->dataDir(), $this->environment === 'dev') !== null) {
                $this->held[] = $entry->id;
                $heldPackages[] = $entry->package;
            }
        }
        foreach ($running as $module) {
            if (in_array($module->package, $heldPackages, true)) {
                continue;
            }
            if ($module->delivered || ($missing[$module->package] ?? false)) {
                continue;
            }
            try {
                ModuleAutoloader::registerLibraries($module);
            } catch (Throwable $e) {
                $message = sprintf('The libraries of the module "%s" do not load: %s', $module->package, $e->getMessage());
                if ($this->candidate !== null) {
                    // The trial reports it as the fault of the module.
                    throw new RuntimeException('[boot] ' . $message, 0, $e);
                }
                error_log($message);
            }
        }
    }

    /** @return list<string> the ids of the modules held in this request (decided once, in the constructor) */
    public function heldModules(): array
    {
        return $this->held;
    }

    public function boot(): void
    {
        if (!$this->booted && $this->candidate !== null) {
            // A container a normal start built for the same set has lost the tag of a foreign account provider and must not stand in
            // for the trial (SEC-17); the trial builds it again, now with the refusal.
            @unlink($this->getBuildDir() . '/' . $this->getContainerClass() . '.php');
        }
        if (!$this->booted) {
            (new EnvironmentCheck())->check($_SERVER + $_ENV, $this->getProjectDir());
        }

        parent::boot();
    }

    public function modules(): ModuleSet
    {
        return $this->modules ??= ModuleSet::of($this->effectiveState());
    }

    /** The modules as registered: the candidate of a trial, otherwise modules.json. */
    public function registeredModules(): ModuleState
    {
        return $this->forced($this->candidate ?? $this->moduleStateFile()->read());
    }

    /** The state with the core modules switched on; a kernel without modules runs none and reads no manifest. */
    private function forced(ModuleState $state): ModuleState
    {
        return $this->withoutModules ? $state : $this->forcedAlways($state);
    }

    private function forcedAlways(ModuleState $state): ModuleState
    {
        return CoreModules::forceOn($state, $this->forcedPackages($this->moduleSource()->packages($state)));
    }

    /**
     * @param array<string, InstalledModule> $packages
     *
     * @return array<string, InstalledModule>
     */
    private function forcedPackages(array $packages): array
    {
        return $this->onlyCore === null
            ? $packages
            : array_filter($packages, fn(InstalledModule $package): bool => !$package->delivered || in_array($package->package, $this->onlyCore, true));
    }

    public function isSafeMode(): bool
    {
        return Setting::SafeMode->in($_SERVER + $_ENV) === '1';
    }

    public function dataDir(): string
    {
        return DataDirectory::resolve(Setting::DataDir->in($_SERVER + $_ENV), $this->getProjectDir());
    }

    public function moduleSource(): ModuleSourceInterface
    {
        return $this->source ??= new FolderModuleSource($this->deliveredDir(), $this->dataDir() . '/modules');
    }

    /**
     * The folder of the modules that come with the application. The one place the module tests replace (TestKernel) to choose
     * which modules count as delivered; a deliberate exception to "nothing only a test sets", see DECISIONS.md.
     */
    protected function deliveredDir(): string
    {
        return $this->getProjectDir() . '/core-modules';
    }

    public function moduleStateFile(): ModuleStateFile
    {
        return new ModuleStateFile($this->dataDir() . '/modules.json');
    }

    /**
     * var/cache/<env>-<hash>: the hash covers the application and what the container is built from: the switched-on
     * modules (id, package, reference, missing) and their folders. Fault messages and descriptions are not part of it.
     */
    public function cacheDirFor(ModuleState $state): string
    {
        // The parent process asks for the directory its child builds, which runs the core modules.
        return $this->cacheDirOf($this->forcedAlways($state));
    }

    private function cacheDirOf(ModuleState $state): string
    {
        $root = InstalledVersions::getRootPackage();
        $modules = [];
        $packages = $this->moduleSource()->packages($state);
        foreach ($state->modules as $id => $entry) {
            if ($entry->enabled && $entry->faulty === null) {
                $modules[$id] = [$entry->package, $entry->reference, $entry->missing, ($packages[$entry->package] ?? null)?->path];
            }
        }
        $content = static::VERSION . '|' . Version::CURRENT . '@' . ($root['reference'] ?? '') . '|' . json_encode($modules, JSON_THROW_ON_ERROR);

        return $this->coreCacheDir() . '-' . substr(hash('xxh128', $content), 0, 12);
    }

    public function getCacheDir(): string
    {
        return $this->cacheDirOf($this->effectiveState());
    }

    public function getBuildDir(): string
    {
        if (isset($_SERVER['APP_BUILD_DIR'])) {
            return $this->coreBuildDir() . substr($this->getCacheDir(), strlen($this->coreCacheDir()));
        }

        return $this->getCacheDir();
    }

    public function registerBundles(): iterable
    {
        yield from $this->frameworkBundles();

        foreach ($this->modules()->loaded() as $manifest) {
            $class = $manifest->bundle();
            yield new $class();
        }
    }

    /** @return array<string, array<mixed>|bool|string|int|float|UnitEnum|null> */
    protected function getKernelParameters(): array
    {
        return $this->coreKernelParameters() + ['vereinshafen.modules.enabled' => array_keys($this->modules()->loaded())];
    }

    protected function build(ContainerBuilder $container): void
    {
        $namespaces = [];
        foreach ($this->modules()->loaded() as $manifest) {
            $namespaces[] = substr($manifest->bundle(), 0, (int) strrpos($manifest->bundle(), '\\'));
        }
        // Before the pass of the router that collects the controllers.
        $container->addCompilerPass(new ModuleRoutingPass($namespaces), PassConfig::TYPE_BEFORE_OPTIMIZATION, 10);

        $container->addCompilerPass(new DefaultMailTransportPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 10);
        $container->addCompilerPass(new QuietValidatorTranslatorPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 10);

        $assets = [];
        $controllers = [];
        $sources = [];
        $entries = $this->effectiveState()->modules;
        $packages = $entries === [] ? [] : $this->moduleSource()->packages($this->effectiveState());
        $own = [$this->getProjectDir() . '/src'];
        foreach ($packages as $package) {
            if ($package->delivered) {
                $own[] = $package->path;
            }
        }
        $container->addCompilerPass(new ForeignAccountProviderPass($own, $this->candidate !== null), PassConfig::TYPE_BEFORE_OPTIMIZATION, -1000);
        foreach ($entries as $id => $entry) {
            if (!$entry->enabled || $entry->faulty !== null || $entry->missing) {
                continue;
            }
            $path = isset($packages[$entry->package]) ? $packages[$entry->package]->path : null;
            foreach (isset($packages[$entry->package]) ? $packages[$entry->package]->sources() : [] as $kind => $origins) {
                $sources[$kind] = array_values(array_unique([...($sources[$kind] ?? []), ...$origins]));
            }
            if ($path === null || !is_dir($path . '/assets')) {
                continue;
            }
            $assets[$path . '/assets'] = (string) $id;
            if (is_dir($path . '/assets/controllers')) {
                $controllers[] = $path . '/assets/controllers';
            }
        }
        $container->setParameter('vereinshafen.modules.sources', $sources);
        if ($assets !== []) {
            $container->prependExtensionConfig('framework', ['asset_mapper' => ['paths' => $assets]]);
        }
        if ($controllers !== []) {
            $container->prependExtensionConfig('stimulus', ['controller_paths' => ['%kernel.project_dir%/assets/controllers', ...$controllers]]);
        }
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $this->coreRoutes($routes);

        foreach ($this->modules()->loaded() as $id => $manifest) {
            $file = dirname((string) (new ReflectionClass($manifest->bundle()))->getFileName(), 2) . '/config/routes.yaml';
            if (is_file($file)) {
                $routes->import($file)->prefix('/' . strtr($id, '_', '-'), false);
            }
        }
    }

    /** The registered modules; a module that would run without its folder or bundle class is missing. */
    private function effectiveState(): ModuleState
    {
        if ($this->effective !== null) {
            return $this->effective;
        }

        $state = $this->candidate ?? $this->moduleStateFile()->read();
        if ($this->withoutModules) {
            // The bundle class is not looked at: it may be the fault that makes the start without modules necessary.
            return $this->effective = new ModuleState(
                array_map(static fn($entry) => $entry->switched(false), $state->modules)
            );
        }

        $packages = $this->moduleSource()->packages($state);
        $state = CoreModules::forceOn($state, $this->forcedPackages($packages));
        if ($this->candidate === null && $this->isSafeMode()) {
            // Only the core modules run.
            return $this->effective = new ModuleState(
                array_map(static fn($entry) => ($packages[$entry->package] ?? null)?->delivered === true ? $entry : $entry->switched(false), $state->modules)
            );
        }

        foreach ($state->modules as $entry) {
            if ($entry->enabled && $entry->faulty === null && !$entry->missing && (in_array($entry->id, $this->held, true) || !$entry->livesIn($packages[$entry->package] ?? null) || !class_exists($entry->bundle))) {
                $state = $state->with($entry->asMissing(true));
            }
        }

        return $this->effective = $state;
    }
}
