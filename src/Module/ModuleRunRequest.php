<?php

namespace Vereinshafen\Core\Module;

use RuntimeException;
use Throwable;
use Vereinshafen\Core\Environment\DataDirectory;
use Vereinshafen\Core\Environment\Setting;
use Vereinshafen\Core\Environment\TimeLimit;
use Vereinshafen\Core\Install\PlainResponse;
use Vereinshafen\Core\Kernel;

/**
 * /system/modules/run/{token} before the kernel: the work of bin/module-process in this request (E87).
 * A fatal error, exhausted memory or the time limit is stored as the failure by a shutdown function.
 */
final class ModuleRunRequest
{
    private static bool $stored = false;

    /** @param array<string, mixed> $config the values of .env.local.php */
    public static function handle(string $projectDir, array $config, string $token): PlainResponse
    {
        foreach ($config as $name => $value) {
            // @phpstan-ignore vereinshafen.environmentRead (copies .env.local.php into the environment; reads only to keep a value already set), vereinshafen.environmentRead (same loop, the second variable)
            if (is_string($value) && !isset($_SERVER[$name]) && !isset($_ENV[$name])) {
                $_SERVER[$name] = $_ENV[$name] = $value;
            }
        }
        $tokens = new ModuleRunToken(DataDirectory::resolve(Setting::DataDir->in($_SERVER), $projectDir) . '/run');
        $run = $tokens->claim($token);
        if ($run === null) {
            return new PlainResponse(404, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store'], 'Not found');
        }

        TimeLimit::set(100);
        register_shutdown_function(static function () use ($tokens, $token, $run): void {
            if (!self::$stored) {
                $last = error_get_last();
                $tokens->store($token, new ModuleRunResult(false, '', $last !== null ? '[' . $run['job'] . '] ' . $last['message'] : 'The request ended before the work was done.'));
            }
        });

        try {
            $output = self::work($projectDir, $run['job'], $run['args'], $run['state']);
            $result = new ModuleRunResult(true, $output, null);
        } catch (Throwable $e) {
            $message = $e->getMessage();
            $result = new ModuleRunResult(false, '', (str_starts_with($message, '[') ? '' : '[' . $run['job'] . '] ') . $message);
        }
        $tokens->store($token, $result);
        self::$stored = true;

        return new PlainResponse(200, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store'], $result->ok ? 'ok' : 'failed');
    }

    /** @param list<string> $args */
    private static function work(string $projectDir, string $job, array $args, ModuleState $state): string
    {
        $environment = is_string($_SERVER['APP_ENV'] ?? null) ? $_SERVER['APP_ENV'] : 'prod';
        $debug = ($_SERVER['APP_DEBUG'] ?? '0') === '1';

        switch ($job) {
            case 'describe':
                return json_encode(ModuleWork::describe($args[0] ?? ''), JSON_THROW_ON_ERROR);
            case 'check':
                ModuleWork::check(new Kernel($environment, $debug, $state), $state);

                return '';
            case 'trial':
                ModuleWork::check(new Kernel($environment, $debug, $state, false, $args), $state);

                return '';
            case 'migrate':
                ModuleWork::migrate(new Kernel($environment, $debug, $state, true), $args[0] ?? '');

                return '';
            case 'assets':
                ModuleWork::compileAssetsKeeping(new Kernel($environment, $debug, $state), ($args[0] ?? '') === 'trial');

                return '';
            default:
                throw new RuntimeException(sprintf('Unknown job "%s".', $job));
        }
    }
}
