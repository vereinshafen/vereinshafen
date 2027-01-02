<?php

namespace Vereinshafen\Module;

use Composer\Semver\Semver;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Translation\TranslatableMessage;
use UnexpectedValueException;
use Vereinshafen\Kernel;
use Vereinshafen\Module\Model\InstalledModule;

/**
 * Finds and reads the modules of the modules directory. A folder without a usable
 * composer.json, or with an id an earlier folder has, is left out.
 */
final readonly class ModuleReader
{
    private EnabledModulesFile $enabledModulesFile;

    public function __construct(
        #[Autowire('%vereinshafen.modules_directory%')]
        private string $modulesDirectory
    ) {
        $this->enabledModulesFile = new EnabledModulesFile($modulesDirectory);
    }

    /**
     * @return list<InstalledModule> usable folders, sorted by folder name
     */
    public function modules(): array
    {
        $modules = [];
        foreach (glob($this->modulesDirectory . '/*', GLOB_ONLYDIR) ?: [] as $folder) {
            $module = $this->readFolder($folder);
            if ($module instanceof InstalledModule) {
                $modules[$module->id] ??= $module;
            }
        }

        return array_values($modules);
    }

    /**
     * One folder, also outside the modules directory (an unpacked upload).
     *
     * @return InstalledModule|TranslatableMessage the module, or why the folder is none
     */
    public function readFolder(string $folder): InstalledModule|TranslatableMessage
    {
        $json = @file_get_contents($folder . '/composer.json');
        if ($json === false) {
            return new TranslatableMessage('module.upload.no_composer_json');
        }
        $composer = json_decode($json, true);
        if (!is_array($composer)) {
            return new TranslatableMessage('module.upload.no_json');
        }
        if (($composer['type'] ?? null) !== 'vereinshafen-module') {
            return new TranslatableMessage('module.upload.wrong_type');
        }
        $id = $composer['extra']['vereinshafen']['id'] ?? null;
        if (!is_string($id) || preg_match('/^[a-z0-9-]+$/', $id) !== 1) {
            return new TranslatableMessage('module.upload.no_id');
        }
        $bundle = $composer['extra']['vereinshafen']['bundle'] ?? null;
        if (!is_string($bundle)) {
            return new TranslatableMessage('module.upload.no_bundle');
        }
        $psr4 = $composer['autoload']['psr-4'] ?? null;
        if (!is_array($psr4) || $psr4 === [] || array_filter($psr4, is_string(...)) !== $psr4) {
            return new TranslatableMessage('module.upload.no_psr4');
        }

        return new InstalledModule(
            $id,
            $folder,
            $bundle,
            $psr4,
            in_array($id, $this->enabledModulesFile->ids(), true),
            is_string($composer['version'] ?? null) ? $composer['version'] : null,
            is_string($composer['description'] ?? null) ? $composer['description'] : null,
            $this->unfit($composer, $folder)
        );
    }

    /**
     * @param array<mixed> $composer
     */
    private function unfit(array $composer, string $folder): ?TranslatableMessage
    {
        $constraint = $composer['extra']['vereinshafen']['require'] ?? null;
        if (!is_string($constraint)) {
            return new TranslatableMessage('module.unfit.no_version');
        }
        try {
            $fits = Semver::satisfies(Kernel::VEREINSHAFEN_VERSION, $constraint);
        } catch (UnexpectedValueException) {
            return new TranslatableMessage('module.unfit.no_constraint', ['%constraint%' => $constraint]);
        }

        if (!$fits) {
            return new TranslatableMessage('module.unfit.version', [
                '%constraint%' => $constraint,
                '%version%' => Kernel::VEREINSHAFEN_VERSION
            ]);
        }

        $require = $composer['require'] ?? [];
        $names = is_array($require) ? array_keys($require) : [];
        $packages = array_filter($names, static fn (int|string $name): bool => str_contains((string) $name, '/'));
        $hasPackages = $packages !== [];
        if ($hasPackages && !is_file($folder . '/vendor/autoload.php')) {
            return new TranslatableMessage('module.unfit.no_packages');
        }

        return null;
    }
}
