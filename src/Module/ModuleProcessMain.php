<?php

namespace Vereinshafen\Core\Module;

use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Throwable;
use Vereinshafen\Core\Kernel;
use Vereinshafen\Core\Schema\MigrationRunner;

/** The program bin/module-process <describe|check|trial|migrate|assets> [arguments]: the state is JSON on standard input, errors go to standard error. */
final class ModuleProcessMain
{
    /**
     * @param list<string>                                           $arguments
     * @param callable(ModuleState, bool, list<string>|null): Kernel $kernel
     */
    public static function run(array $arguments, string $stdin, callable $kernel): int
    {
        try {
            $state = trim($stdin) === '' ? new ModuleState() : ModuleState::fromJson($stdin);
            switch ($arguments[0] ?? '') {
                case 'describe':
                    $module = InstalledModule::fromFolder($arguments[1] ?? '');
                    ModuleAutoloader::register($module);
                    $class = $module->manifest;
                    $manifest = class_exists($class) ? new $class() : null;
                    if (!$manifest instanceof ModuleInterface) {
                        throw new RuntimeException(sprintf('[describe] "%s" is not the manifest of a module.', $class));
                    }
                    echo json_encode([
                        'id' => $manifest->id(),
                        'version' => $manifest->version(),
                        'bundle' => $manifest->bundle(),
                        'requires' => $manifest->requires(),
                        'optional' => $manifest->optional(),
                        'name' => $manifest->name(),
                        'description' => $manifest->description(),
                    ], JSON_THROW_ON_ERROR);

                    return 0;
                case 'check':
                case 'trial':
                    // The kernel (its class loaders) comes first. It takes a module without its bundle class as missing; for a trial that is a failure.
                    $app = $kernel($state, false, $arguments[0] === 'trial' ? array_slice($arguments, 1) : null);
                    foreach ($state->modules as $entry) {
                        if ($entry->enabled && $entry->faulty === null && !$entry->missing && !class_exists($entry->bundle)) {
                            throw new RuntimeException(sprintf('[boot] The class "%s" of the module "%s" does not exist.', $entry->bundle, $entry->id));
                        }
                    }
                    (new ModuleStartCheck())->run($app);

                    return 0;
                case 'migrate':
                    // No module is loaded: a broken core module must not fail the migration of another.
                    $app = $kernel($state, true, null);
                    $app->boot();
                    $runner = $app->getContainer()->get(MigrationRunner::class);
                    if (!$runner instanceof MigrationRunner) {
                        throw new RuntimeException('[migrate] The migration runner is missing.');
                    }
                    $runner->migrate($arguments[1] ?? '');

                    return 0;
                case 'assets':
                    $app = $kernel($state, false, null);
                    $console = new Application($app);
                    $console->setAutoExit(false);
                    $output = new BufferedOutput();
                    if ($console->run(new ArrayInput(['command' => 'asset-map:compile']), $output) !== 0) {
                        throw new RuntimeException('[assets] ' . mb_substr(trim($output->fetch()), 0, 1000));
                    }

                    return 0;
                default:
                    fwrite(STDERR, "Usage: module-process <describe|check|trial|migrate|assets> [arguments]\n");

                    return 2;
            }
        } catch (Throwable $e) {
            $message = $e->getMessage();
            fwrite(STDERR, (str_starts_with($message, '[') ? '' : '[' . ($arguments[0] ?? 'process') . '] ') . $message . "\n");

            return 1;
        }
    }
}
