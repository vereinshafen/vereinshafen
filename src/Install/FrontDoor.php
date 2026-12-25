<?php

namespace Vereinshafen\Core\Install;

use Throwable;
use Vereinshafen\Core\Environment\DataDirectory;
use Vereinshafen\Core\Environment\Setting;
use Vereinshafen\Core\Version;

/** Decides before Symfony is loaded where a request goes. */
final class FrontDoor
{
    /**
     * @param array<string, mixed> $env  the real environment ($_SERVER + $_ENV)
     * @param string               $path the requested path
     */
    public static function route(string $projectDir, array $env, string $path = '/', string $method = 'GET'): FrontDoorRoute
    {
        if (Emergency::maintenance(self::dataDir($projectDir, $env))) {
            return FrontDoorRoute::Maintenance;
        }
        if (is_file($projectDir . '/.env') || Setting::DatabaseUrl->in($env) !== '') {
            return self::application($projectDir, $env, $path, $method);
        }
        if (!is_file($projectDir . '/.env.local.php')) {
            return FrontDoorRoute::Installer;
        }

        $installed = (new InstalledVersion(self::dataDir($projectDir, $env)))->read();
        if ($installed === null) {
            return FrontDoorRoute::Schema;
        }

        return version_compare($installed, Version::CURRENT) === 0 ? self::application($projectDir, $env, $path, $method) : FrontDoorRoute::Update;
    }

    /**
     * The module work of a browser (/system/modules/run/<token>) is answered before the kernel boots.
     * Where no process can be started, a GET request advances a queued take-over (not the cron address, which does so itself).
     *
     * @param array<string, mixed> $env
     */
    private static function application(string $projectDir, array $env, string $path, string $method): FrontDoorRoute
    {
        if (str_starts_with($path, '/system/modules/run/')) {
            return FrontDoorRoute::ModuleRun;
        }
        if ($method === 'GET' && !function_exists('proc_open') && !str_starts_with($path, '/cron/') && is_file(self::dataDir($projectDir, $env) . '/run/takeover-modules.json')) {
            return FrontDoorRoute::TakeOver;
        }

        return FrontDoorRoute::Application;
    }

    /**
     * The values the take-over needs: the environment, then .env.local.php. In the test environment the bootstrap of
     * the tests has written the full name of the test database into DATABASE_URL (tests/Support/TestDatabase.php).
     *
     * @param array<string, mixed> $env
     *
     * @return array<string, mixed>
     */
    public static function takeOverConfig(string $projectDir, array $env): array
    {
        $config = array_filter($env, is_string(...)) + self::localConfig($projectDir);

        return $config;
    }

    /**
     * One step of the queued take-over, for a GET request. A redirect to the address of the request while the run goes on;
     * null when the lease is busy, the run is finished or the step cannot be made: the request goes on to the application.
     * Needs the autoloader and the environment of the application.
     *
     * @param array<string, mixed> $env the real environment after the runtime has read the .env files
     */
    public static function takeOverStep(string $projectDir, array $env, string $requestUri): ?PlainResponse
    {
        $config = self::takeOverConfig($projectDir, $env);
        try {
            $status = \Vereinshafen\Core\Module\ModuleTakeOver::ofApplication($projectDir, $config)->advance()->status;
        } catch (Throwable) {
            return null;
        }

        return $status === \Vereinshafen\Core\Step\StepStatus::Working
            ? new PlainResponse(303, ['Location' => self::localPath($requestUri), 'Cache-Control' => 'no-store'], '')
            : null;
    }

    /** A local path from the parsed path and query of a request address, never the raw address: one leading slash, no host, no control characters. */
    public static function localPath(string $requestUri): string
    {
        $parts = parse_url($requestUri);
        $path = '/' . ltrim(str_replace('\\', '/', is_array($parts) && is_string($parts['path'] ?? null) ? $parts['path'] : ''), '/');
        $query = is_array($parts) && is_string($parts['query'] ?? null) && $parts['query'] !== '' ? '?' . $parts['query'] : '';

        return preg_replace('/[\x00-\x1f\x7f]/', '', $path . $query) ?? '/';
    }

    /** @param array<string, mixed> $env */
    public static function dataDir(string $projectDir, array $env): string
    {
        return DataDirectory::resolve(Setting::DataDir->in($env + self::localConfig($projectDir)), $projectDir);
    }

    /** The maintenance page: 503, the browser may ask again after a minute. */
    public static function maintenancePage(string $projectDir): PlainResponse
    {
        $texts = InstallPage::texts($projectDir);
        $stylesheet = InstallPage::stylesheet($projectDir);

        ob_start();
        require $projectDir . '/templates/install/maintenance.html.php';

        return new PlainResponse(503, ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-store', 'Retry-After' => '60'], (string) ob_get_clean());
    }

    /**
     * The values of .env.local.php if it exists, else [].
     *
     * @return array<string, mixed>
     */
    public static function localConfig(string $projectDir): array
    {
        $file = $projectDir . '/.env.local.php';
        $values = is_file($file) ? require $file : [];

        return is_array($values) ? $values : [];
    }
}
