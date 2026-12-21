<?php

namespace Vereinshafen\Core\Module;

use Throwable;
use Vereinshafen\Core\Kernel;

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
                    echo json_encode(ModuleWork::describe($arguments[1] ?? ''), JSON_THROW_ON_ERROR);

                    return 0;
                case 'check':
                case 'trial':
                    $app = $kernel($state, false, $arguments[0] === 'trial' ? array_slice($arguments, 1) : null);
                    ModuleWork::check($app, $state);

                    return 0;
                case 'migrate':
                    ModuleWork::migrate($kernel($state, true, null), $arguments[1] ?? '');

                    return 0;
                case 'assets':
                    $app = $kernel($state, false, null);
                    ModuleWork::compileAssets($app);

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
