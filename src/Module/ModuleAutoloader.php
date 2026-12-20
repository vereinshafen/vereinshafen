<?php

namespace Vereinshafen\Core\Module;

/** Appended class loaders for the PSR-4 entries of module folders, each folder once per process; runs no code of a module. */
final class ModuleAutoloader
{
    /** @var array<string, true> */
    private static array $registered = [];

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
}
