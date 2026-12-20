<?php

namespace Vereinshafen\Core\Module;

use Throwable;

/** The modules that come with the application are always on. */
final class CoreModules
{
    /**
     * The state with every delivered package switched on, not faulty, not missing; a package without an entry gets
     * one built from its manifest (its class loader is registered first, reference ''), which replaces an entry with
     * the same id from another package. Other entries stay as they are.
     *
     * @param array<string, InstalledModule> $packages
     *
     * @throws CoreModuleBrokenException when the manifest of such a package cannot be used
     */
    public static function forceOn(ModuleState $state, array $packages): ModuleState
    {
        foreach ($packages as $package) {
            if (!$package->delivered) {
                continue;
            }
            $entry = null;
            foreach ($state->modules as $candidate) {
                if ($candidate->package === $package->package) {
                    $entry = $candidate;
                    break;
                }
            }
            $state = $state->with(($entry ?? self::build($package))->switched(true)->asMissing(false));
        }

        return $state;
    }

    private static function build(InstalledModule $package): ModuleEntry
    {
        ModuleAutoloader::register($package);
        try {
            if (!class_exists($package->manifest)) {
                throw new CoreModuleBrokenException('the manifest class ' . $package->manifest . ' does not exist');
            }
            $manifest = new ($package->manifest)();
            if (!$manifest instanceof ModuleInterface) {
                throw new CoreModuleBrokenException($package->manifest . ' is not a module manifest');
            }

            return (new ModuleEntry(
                $manifest->id(),
                $package->package,
                $package->manifest,
                $manifest->bundle(),
                $manifest->version(),
                '',
                true,
                folder: $package->folder,
            ))->described(new ModuleDescription(
                $manifest->id(),
                $manifest->version(),
                $manifest->bundle(),
                $manifest->requires(),
                $manifest->optional(),
                $manifest->name(),
                $manifest->description(),
            ));
        } catch (CoreModuleBrokenException $e) {
            throw new CoreModuleBrokenException(sprintf('The core module "%s" cannot run: %s', $package->package, $e->getMessage()), 0, $e);
        } catch (Throwable $e) {
            throw new CoreModuleBrokenException(sprintf('The core module "%s" cannot run: %s', $package->package, $e->getMessage()), 0, $e);
        }
    }
}
