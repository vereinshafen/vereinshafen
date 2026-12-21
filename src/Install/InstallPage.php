<?php

namespace Vereinshafen\Core\Install;

use Symfony\Component\Yaml\Yaml;

/** What the pages written without Symfony share: the texts "install.*" and the Tabler stylesheet. */
final class InstallPage
{
    /** @return array<string, string> */
    public static function texts(string $projectDir): array
    {
        $all = Yaml::parseFile($projectDir . '/translations/core.de.yaml');
        $texts = is_array($all) && is_array($all['install'] ?? null) ? $all['install'] : [];

        return array_map(static fn(mixed $text): string => is_string($text) ? $text : '', $texts);
    }

    /** @return string|null the address of the compiled Tabler CSS, null before the assets are compiled */
    public static function stylesheet(string $projectDir): ?string
    {
        $manifest = $projectDir . '/public/assets/manifest.json';
        if (!is_file($manifest)) {
            return null;
        }
        $map = json_decode((string) file_get_contents($manifest), true);

        return is_array($map) && is_string($map['tabler/tabler.min.css'] ?? null) ? $map['tabler/tabler.min.css'] : null;
    }
}
