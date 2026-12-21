<?php

namespace Vereinshafen\Core\Module;

use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Filesystem\Filesystem;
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

    /**
     * compileAssets() with the same guard as ModuleProcess::compileAssets: the files the command deletes are put back
     * when it fails, and after a trial; a file that did not exist before is removed.
     */
    public static function compileAssetsKeeping(Kernel $app, bool $trial): void
    {
        $directory = $app->getProjectDir() . '/public/assets';
        $filesystem = new Filesystem();
        $keep = $directory . '/.keep-' . bin2hex(random_bytes(4));
        $kept = [];
        foreach (glob($directory . '/{manifest,importmap,entrypoint.*}.json', GLOB_BRACE) ?: [] as $file) {
            $filesystem->copy($file, $keep . '/' . basename($file), true);
            $kept[] = basename($file);
        }
        $ok = false;
        try {
            self::compileAssets($app);
            $ok = true;
        } finally {
            if (!$ok || $trial) {
                foreach (glob($directory . '/{manifest,importmap,entrypoint.*}.json', GLOB_BRACE) ?: [] as $file) {
                    if (!in_array(basename($file), $kept, true)) {
                        $filesystem->remove($file);
                    }
                }
                foreach ($kept as $name) {
                    $filesystem->rename($keep . '/' . $name, $directory . '/' . $name, true);
                }
            }
            $filesystem->remove($keep);
        }
    }
}
