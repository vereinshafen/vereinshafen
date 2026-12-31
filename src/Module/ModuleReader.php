<?php

namespace Vereinshafen\Module;

use Composer\Semver\Semver;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Kernel;

/**
 * Finds and reads the modules of the modules directory. A folder without a usable
 * composer.json is skipped, with a reason.
 */
final readonly class ModuleReader
{
    private EnabledModules $enabledModules;

    public function __construct(#[Autowire('%vereinshafen.modules_directory%')] private string $modulesDirectory)
    {
        $this->enabledModules = new EnabledModules($modulesDirectory);
    }

    /**
     * @return list<InstalledModule> usable folders, sorted by folder name
     */
    public function modules(): array
    {
        return array_values(array_filter($this->readAll(), static fn ($result) => $result instanceof InstalledModule));
    }

    /**
     * @return array<string, TranslatableMessage> folder name => why it is skipped
     */
    public function skippedFolders(): array
    {
        return array_filter($this->readAll(), static fn ($result) => $result instanceof TranslatableMessage);
    }

    /**
     * One folder, also outside the modules directory (an unpacked upload).
     */
    public function readFolder(string $folder): InstalledModule|TranslatableMessage
    {
        $path = $folder . '/composer.json';
        if (!is_file($path)) {
            return new TranslatableMessage('module.skipped.no_composer_json');
        }
        $json = @file_get_contents($path);
        if ($json === false) {
            return new TranslatableMessage('module.skipped.unreadable');
        }
        $composer = json_decode($json, true);
        if (!is_array($composer)) {
            return new TranslatableMessage('module.skipped.no_json');
        }
        if (($composer['type'] ?? null) !== 'vereinshafen-module') {
            return new TranslatableMessage('module.skipped.wrong_type');
        }
        $id = $composer['extra']['vereinshafen']['id'] ?? null;
        if (!is_string($id) || preg_match('/^[a-z0-9-]+$/', $id) !== 1) {
            return new TranslatableMessage('module.skipped.no_id');
        }
        $bundle = $composer['extra']['vereinshafen']['bundle'] ?? null;
        if (!is_string($bundle)) {
            return new TranslatableMessage('module.skipped.no_bundle');
        }
        $psr4 = $composer['autoload']['psr-4'] ?? null;
        if (!is_array($psr4) || $psr4 === [] || array_filter($psr4, is_string(...)) !== $psr4) {
            return new TranslatableMessage('module.skipped.no_psr4');
        }

        return new InstalledModule(
            $id,
            $folder,
            $bundle,
            $psr4,
            in_array($id, $this->enabledModules->ids(), true),
            is_string($composer['version'] ?? null) ? $composer['version'] : null,
            is_string($composer['description'] ?? null) ? $composer['description'] : null,
            $this->unfit($composer['require']['vereinshafen/vereinshafen'] ?? null)
        );
    }

    private function unfit(mixed $constraint): ?TranslatableMessage
    {
        if (!is_string($constraint)) {
            return new TranslatableMessage('module.unfit.no_version');
        }
        try {
            $fits = Semver::satisfies(Kernel::VEREINSHAFEN_VERSION, $constraint);
        } catch (\UnexpectedValueException) {
            return new TranslatableMessage('module.unfit.no_constraint', ['%constraint%' => $constraint]);
        }

        return $fits ? null : new TranslatableMessage('module.unfit.version', [
            '%constraint%' => $constraint,
            '%version%' => Kernel::VEREINSHAFEN_VERSION
        ]);
    }

    /**
     * @return array<string, InstalledModule|TranslatableMessage> folder name => result, sorted by folder name
     */
    private function readAll(): array
    {
        $folders = glob($this->modulesDirectory . '/*', GLOB_ONLYDIR) ?: [];
        sort($folders);

        $results = [];
        $folderOfId = [];
        foreach ($folders as $folder) {
            $result = $this->readFolder($folder);
            if ($result instanceof InstalledModule) {
                if (isset($folderOfId[$result->id])) {
                    $result = new TranslatableMessage('module.skipped.id_used', [
                        '%id%' => $result->id,
                        '%folder%' => $folderOfId[$result->id]
                    ]);
                } else {
                    $folderOfId[$result->id] = basename($folder);
                }
            }
            $results[basename($folder)] = $result;
        }

        return $results;
    }
}
