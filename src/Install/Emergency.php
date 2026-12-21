<?php

namespace Vereinshafen\Core\Install;

/** The emergency files in <data dir>/emergency/; read before Symfony is loaded, so this class needs nothing else. */
final class Emergency
{
    public static function maintenance(string $dataDir): bool
    {
        return is_file($dataDir . '/emergency/maintenance');
    }

    public static function safeMode(string $dataDir): bool
    {
        return is_file($dataDir . '/emergency/safe-mode');
    }

    /** @return list<string>|null the module ids listed in disable-module, null without the file */
    public static function disableModule(string $dataDir): ?array
    {
        $content = @file_get_contents($dataDir . '/emergency/disable-module');
        if ($content === false) {
            return null;
        }

        return array_values(array_filter(array_map('trim', preg_split('/\R/', $content) ?: []), static fn(string $id): bool => $id !== ''));
    }

    public static function removeDisableModule(string $dataDir): void
    {
        @unlink($dataDir . '/emergency/disable-module');
    }
}
