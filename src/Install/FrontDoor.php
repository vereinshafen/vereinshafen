<?php

namespace Vereinshafen\Core\Install;

use Vereinshafen\Core\Environment\DataDirectory;
use Vereinshafen\Core\Version;

/** Decides before Symfony is loaded where a request goes. */
final class FrontDoor
{
    /**
     * @param array<string, mixed> $env  the real environment ($_SERVER + $_ENV)
     * @param string               $path the requested path
     */
    public static function route(string $projectDir, array $env, string $path = '/'): FrontDoorRoute
    {
        if (Emergency::maintenance(self::dataDir($projectDir, $env))) {
            return FrontDoorRoute::Maintenance;
        }
        $database = $env['DATABASE_URL'] ?? '';
        if (is_file($projectDir . '/.env') || (is_string($database) && $database !== '')) {
            return self::application($path);
        }
        if (!is_file($projectDir . '/.env.local.php')) {
            return FrontDoorRoute::Installer;
        }

        $installed = (new InstalledVersion(self::dataDir($projectDir, $env)))->read();
        if ($installed === null) {
            return FrontDoorRoute::Schema;
        }

        return version_compare($installed, Version::CURRENT) === 0 ? self::application($path) : FrontDoorRoute::Update;
    }

    /** The module work of a browser (/system/modules/run/<token>) is answered before the kernel boots. */
    private static function application(string $path): FrontDoorRoute
    {
        return str_starts_with($path, '/system/modules/run/') ? FrontDoorRoute::ModuleRun : FrontDoorRoute::Application;
    }

    /** @param array<string, mixed> $env */
    public static function dataDir(string $projectDir, array $env): string
    {
        $configured = $env['VEREINSHAFEN_DATA_DIR'] ?? self::localConfig($projectDir)['VEREINSHAFEN_DATA_DIR'] ?? '';

        return DataDirectory::resolve(is_string($configured) ? $configured : '', $projectDir);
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
