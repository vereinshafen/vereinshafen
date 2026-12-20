<?php

namespace Vereinshafen\Core\Module;

use Composer\Autoload\ClassLoader;
use Composer\InstalledVersions;
use Throwable;

/** Appended class loaders for the PSR-4 entries of module folders, each folder once per process; runs no code of a module. */
final class ModuleAutoloader
{
    /** @var array<string, true> */
    private static array $registered = [];

    /** @var array<string, true> */
    private static array $libraries = [];

    public static function register(InstalledModule ...$modules): void
    {
        foreach ($modules as $module) {
            if (isset(self::$registered[$module->path])) {
                continue;
            }
            self::$registered[$module->path] = true;
            $autoload = $module->autoload;
            spl_autoload_register(static function (string $class) use ($autoload): void {
                foreach ($autoload as $prefix => $folders) {
                    if (!str_starts_with($class, $prefix)) {
                        continue;
                    }
                    foreach ($folders as $folder) {
                        $file = $folder . '/' . strtr(substr($class, strlen($prefix)), '\\', '/') . '.php';
                        if (is_file($file)) {
                            require_once $file;

                            return;
                        }
                    }
                }
            });
        }
    }

    /**
     * The libraries of the module's own vendor/ folder, for a module that runs: its Composer maps are read, its
     * vendor/autoload.php never is. Packages the application has, other modules and the module itself are left out.
     * A vendor/ that is missing loads nothing; one that cannot be read or runs into an error throws, the kernel decides what that means.
     *
     * @throws Throwable
     */
    public static function registerLibraries(InstalledModule $module): void
    {
        if (isset(self::$libraries[$module->path])) {
            return;
        }
        self::$libraries[$module->path] = true;
        $composer = $module->path . '/vendor/composer';
        $installed = @include $composer . '/installed.php';
        if (!is_array($installed) || !is_array($installed['versions'] ?? null)) {
            return;
        }
        $own = [];
        foreach ($installed['versions'] as $name => $package) {
            $path = is_array($package) && is_string($package['install_path'] ?? null) ? realpath($package['install_path']) : false;
            if ($path === false) {
                continue;
            }
            $keep = $path !== $module->path
                && ($package['type'] ?? '') !== 'vereinshafen-module'
                && !InstalledVersions::isInstalled((string) $name);
            $own[$path] = $keep;
        }
        $wanted = static function (string $file) use ($own): bool {
            $real = realpath($file);
            if ($real === false) {
                return false;
            }
            $best = null;
            foreach ($own as $path => $keep) {
                if (str_starts_with($real, $path . '/') && ($best === null || strlen($path) > strlen($best))) {
                    $best = $path;
                }
            }

            return $best !== null && $own[$best];
        };

        // The maps as they are; a file found is used only when it lies in a package the application lacks.
        $loader = new ClassLoader();
        foreach (self::map($composer . '/autoload_psr4.php') as $prefix => $folders) {
            $loader->setPsr4((string) $prefix, array_values(array_filter((array) $folders, 'is_string')));
        }
        foreach (self::map($composer . '/autoload_namespaces.php') as $prefix => $folders) {
            $loader->set((string) $prefix, array_values(array_filter((array) $folders, 'is_string')));
        }
        $loader->addClassMap(array_filter(self::map($composer . '/autoload_classmap.php'), 'is_string'));
        spl_autoload_register(static function (string $class) use ($loader, $wanted): void {
            $file = $loader->findFile($class);
            if ($file !== false && $wanted($file)) {
                require_once $file;
            }
        });

        foreach (self::map($composer . '/autoload_files.php') as $id => $file) {
            if (is_string($file) && $wanted($file) && empty($GLOBALS['__composer_autoload_files'][$id])) {
                $GLOBALS['__composer_autoload_files'][$id] = true;
                require $file;
            }
        }
    }

    /** @return array<array-key, mixed> */
    private static function map(string $file): array
    {
        $map = is_file($file) ? @include $file : [];

        return is_array($map) ? $map : [];
    }
}
