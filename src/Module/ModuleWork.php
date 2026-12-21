<?php

namespace Vereinshafen\Core\Module;

use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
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

    /** Compiles the assets (asset-map:compile) of the modules the kernel was built with. */
    public static function compileAssets(Kernel $app): void
    {
        $console = new Application($app);
        $console->setAutoExit(false);
        $output = new BufferedOutput();
        if ($console->run(new ArrayInput(['command' => 'asset-map:compile']), $output) !== 0) {
            throw new RuntimeException('[assets] ' . mb_substr(trim($output->fetch()), 0, 1000));
        }
    }
}
