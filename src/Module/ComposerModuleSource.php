<?php

namespace Vereinshafen\Core\Module;

use Composer\InstalledVersions;

/** Finds the installed Composer packages of the type vereinshafen-module. */
final class ComposerModuleSource implements ModuleSourceInterface
{
    public const string TYPE = 'vereinshafen-module';

    public function packages(): array
    {
        $packages = [];
        foreach (InstalledVersions::getInstalledPackagesByType(self::TYPE) as $name) {
            $installPath = InstalledVersions::getInstallPath($name);
            $path = $installPath === null ? false : realpath($installPath);
            $json = $path === false ? false : @file_get_contents($path . '/composer.json');
            if ($path === false || $json === false) {
                continue;
            }
            $composer = json_decode($json, true);
            $manifest = is_array($composer) && is_array($composer['extra'] ?? null) && is_array($composer['extra']['vereinshafen'] ?? null)
                ? ($composer['extra']['vereinshafen']['module'] ?? null)
                : null;
            if (!is_string($manifest) || $manifest === '') {
                continue;
            }
            $packages[$name] = new InstalledModule(
                $name,
                $path,
                $manifest,
                (InstalledVersions::getPrettyVersion($name) ?? '') . '@' . (InstalledVersions::getReference($name) ?? '')
            );
        }

        return $packages;
    }
}
