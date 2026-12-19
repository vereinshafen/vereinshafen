<?php

namespace Vereinshafen\Core\Environment;

/** Where the data directory lies: VEREINSHAFEN_DATA_DIR, or var/data of the project; a relative path starts at the project. */
final class DataDirectory
{
    public static function resolve(string $configured, string $projectDir): string
    {
        $dir = $configured === '' ? 'var/data' : $configured;
        if (!preg_match('~^(/|[A-Za-z]:[\\\\/])~', $dir)) {
            $dir = $projectDir . '/' . $dir;
        }

        return $dir;
    }
}
