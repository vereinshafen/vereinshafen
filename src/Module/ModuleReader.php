<?php

namespace Vereinshafen\Module;

/**
 * Finds and reads the modules of the modules directory. A folder without a usable
 * composer.json is skipped.
 */
final readonly class ModuleReader
{
    public function __construct(private string $modulesDirectory)
    {
    }

    /**
     * @return list<InstalledModule>
     */
    public function modules(): array
    {
        $enabledIds = $this->enabledIds();
        $folders = glob($this->modulesDirectory . '/*', GLOB_ONLYDIR) ?: [];
        sort($folders);

        $modules = [];
        foreach ($folders as $folder) {
            $json = @file_get_contents($folder . '/composer.json');
            $composer = $json === false ? null : json_decode($json, true);
            $id = $composer['extra']['vereinshafen']['id'] ?? null;
            $bundle = $composer['extra']['vereinshafen']['bundle'] ?? null;
            $psr4 = $composer['autoload']['psr-4'] ?? null;
            if (
                !is_string($id)
                || preg_match('/^[a-z0-9-]+$/', $id) !== 1
                || !is_string($bundle)
                || !is_array($psr4)
                || $psr4 === []
                || array_filter($psr4, is_string(...)) !== $psr4
            ) {
                continue;
            }
            $modules[] = new InstalledModule($id, $folder, $bundle, $psr4, in_array($id, $enabledIds, true));
        }

        return $modules;
    }

    /**
     * @return list<string>
     */
    private function enabledIds(): array
    {
        $json = @file_get_contents($this->modulesDirectory . '/enabled.json');

        return $json === false ? [] : json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }
}
