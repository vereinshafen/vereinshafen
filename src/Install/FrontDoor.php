<?php

namespace Vereinshafen\Core\Install;

use Vereinshafen\Core\Environment\DataDirectory;

/** Decides before Symfony is loaded where a request goes. */
final class FrontDoor
{
    /** @param array<string, mixed> $env the real environment ($_SERVER + $_ENV) */
    public static function route(string $projectDir, array $env): FrontDoorRoute
    {
        $database = $env['DATABASE_URL'] ?? '';
        if (is_file($projectDir . '/.env') || (is_string($database) && $database !== '')) {
            return FrontDoorRoute::Application;
        }
        if (!is_file($projectDir . '/.env.local.php')) {
            return FrontDoorRoute::Installer;
        }

        $configured = $env['VEREINSHAFEN_DATA_DIR'] ?? self::localConfig($projectDir)['VEREINSHAFEN_DATA_DIR'] ?? '';
        $dataDir = DataDirectory::resolve(is_string($configured) ? $configured : '', $projectDir);

        return (new InstalledVersion($dataDir))->read() === null ? FrontDoorRoute::Schema : FrontDoorRoute::Application;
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
