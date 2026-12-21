<?php

namespace Vereinshafen\Core\Module;

use RuntimeException;
use Vereinshafen\Core\Kernel;
use Vereinshafen\Core\Schema\MigrationRunner;

/** The work of bin/module-process, callable in the request itself where no process can be started. */
final class ModuleWork
{
    /** @return array{id: string, version: string, bundle: string, requires: list<string>, optional: list<string>, name: string, description: string} */
    public static function describe(string $folder): array
    {
        $module = InstalledModule::fromFolder($folder);
        ModuleAutoloader::register($module);
        $class = $module->manifest;
        $manifest = class_exists($class) ? new $class() : null;
        if (!$manifest instanceof ModuleInterface) {
            throw new RuntimeException(sprintf('[describe] "%s" is not the manifest of a module.', $class));
        }

        return [
            'id' => $manifest->id(),
            'version' => $manifest->version(),
            'bundle' => $manifest->bundle(),
            'requires' => $manifest->requires(),
            'optional' => $manifest->optional(),
            'name' => $manifest->name(),
            'description' => $manifest->description(),
        ];
    }

    /** The kernel (its class loaders) must be built first: it takes a module without its bundle class as missing, which is a failure here. */
    public static function check(Kernel $app, ModuleState $state): void
    {
        foreach ($state->modules as $entry) {
            if ($entry->enabled && $entry->faulty === null && !$entry->missing && !class_exists($entry->bundle)) {
                throw new RuntimeException(sprintf('[boot] The class "%s" of the module "%s" does not exist.', $entry->bundle, $entry->id));
            }
        }
        (new ModuleStartCheck())->run($app);
    }

    /** The kernel is built without modules: a broken core module must not fail the migration of another. */
    public static function migrate(Kernel $app, string $id): void
    {
        $app->boot();
        $runner = $app->getContainer()->get(MigrationRunner::class);
        if (!$runner instanceof MigrationRunner) {
            throw new RuntimeException('[migrate] The migration runner is missing.');
        }
        $runner->migrate($id);
    }
}
