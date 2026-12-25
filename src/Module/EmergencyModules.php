<?php

namespace Vereinshafen\Core\Module;

use Vereinshafen\Core\Install\Emergency;

/** The file emergency/disable-module: switches the listed modules and those requiring them off, then removes the file. */
final class EmergencyModules
{
    // @phpstan-ignore vereinshafen.unaskedWrite (the emergency file of the operator switches modules off without a login (SEC-20))
    public static function apply(string $projectDir, string $dataDir): void
    {
        $ids = Emergency::disableModule($dataDir);
        if ($ids === null) {
            return;
        }
        $file = new ModuleStateFile($dataDir . '/modules.json');
        $file->exclusive(static function () use ($file, $ids, $projectDir, $dataDir): void {
            $state = $file->read();
            $packages = (new FolderModuleSource($projectDir . '/core-modules', $dataDir . '/modules'))->packages($state);
            $off = [];
            foreach ($ids as $id) {
                $entry = $state->modules[$id] ?? null;
                if ($entry !== null && ($packages[$entry->package] ?? null)?->delivered !== true) {
                    $off[$id] = true;
                }
            }
            // Dependents: a module whose requirements, directly or through others, include a listed one.
            do {
                $grown = false;
                foreach ($state->modules as $id => $entry) {
                    if (!isset($off[$id]) && array_intersect_key(array_flip($entry->requires), $off) !== []) {
                        $off[$id] = true;
                        $grown = true;
                    }
                }
            } while ($grown);
            $changed = false;
            foreach (array_keys($off) as $id) {
                if ($state->modules[$id]->enabled) {
                    $state = $state->with($state->modules[$id]->switched(false));
                    $changed = true;
                }
            }
            if ($changed) {
                $file->write($state);
            }
        });
        Emergency::removeDisableModule($dataDir);
    }
}
