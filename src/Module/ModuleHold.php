<?php

namespace Vereinshafen\Core\Module;

use Throwable;

/**
 * Files of a take-over in <data dir>/run/:
 * - takeover-modules.json: JSON list of the module ids being taken over, in order. While it names an id
 *   the kernel holds that module.
 */
final class ModuleHold
{
    public const string QUEUE = 'takeover-modules.json';

    /**
     * Why a running module (enabled, not faulty, not a core module) is held in this request, or null when it runs.
     * Held when its id is in the queue, the package found is not the one it was taken in from, the manifest
     * class cannot be loaded or instantiated (any Throwable is caught), version() differs from installedVersion,
     * or the version in composer.json differs from the part of the stored reference before "@".
     * $live (kernel environment dev, the local installation of a mounted module folder): the queue does not hold,
     * and an error while loading the manifest is rethrown (error page) instead of holding the module.
     * Registers only the psr-4 autoloader of the module to ask the manifest; never its libraries.
     */
    public static function reason(ModuleEntry $entry, ?InstalledModule $package, string $dataDir, bool $live = false): ?string
    {
        if (!$live && in_array($entry->id, self::queued($dataDir), true)) {
            return 'The module is being taken over.';
        }
        if ($package === null || !$entry->livesIn($package)) {
            return 'The folder of the module is not there.';
        }
        if ($entry->reference !== '' && $package->version !== explode('@', $entry->reference, 2)[0]) {
            return sprintf('The composer.json names version %s, version %s was taken over.', $package->version, $entry->installedVersion);
        }
        try {
            ModuleAutoloader::register($package);
            $manifest = new ($entry->manifest)();
            if (!$manifest instanceof ModuleInterface) {
                return 'The manifest class is not a module.';
            }
            $version = $manifest->version();
        } catch (Throwable $e) {
            if ($live) {
                throw $e;
            }

            return 'The manifest of the module cannot be loaded: ' . $e->getMessage();
        }

        return $version === $entry->installedVersion ? null : sprintf('The code is in version %s, version %s was taken over.', $version, $entry->installedVersion);
    }

    /** @return list<string> the ids in the queue file; [] when there is none or it cannot be read */
    public static function queued(string $dataDir): array
    {
        $json = @file_get_contents($dataDir . '/run/' . self::QUEUE);
        $list = $json === false ? null : json_decode($json, true);

        return is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
    }
}
