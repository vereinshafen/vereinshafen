<?php

namespace Vereinshafen\Core\Module;

/** Direct subfolders of both directories, links included; a directory that does not exist is empty. */
final class FolderModuleSource implements ModuleSourceInterface
{
    public function __construct(private readonly string $deliveredDir, private readonly string $copiedDir)
    {
    }

    public function packages(?ModuleState $state = null): array
    {
        return $this->scan($state)[0];
    }

    public function unused(?ModuleState $state = null): array
    {
        return $this->scan($state)[1];
    }

    public function brokenCore(): array
    {
        $broken = [];
        foreach ($this->folders($this->deliveredDir) as $folder) {
            try {
                InstalledModule::fromFolder($folder, true);
            } catch (ModuleFolderException $e) {
                $broken[mb_scrub(basename($this->deliveredDir) . '/' . basename($folder), 'UTF-8')] = $e->getMessage();
            }
        }

        return $broken;
    }

    /** @return array{array<string, InstalledModule>, array<string, string>} */
    private function scan(?ModuleState $state): array
    {
        $recorded = [];
        foreach ($state === null ? [] : $state->modules as $entry) {
            if ($entry->folder !== '') {
                $recorded[$entry->package] = $entry->folder;
            }
        }

        $unused = [];
        $found = [];
        $chosen = [];
        foreach ([[$this->deliveredDir, true], [$this->copiedDir, false]] as [$directory, $delivered]) {
            foreach ($this->folders($directory) as $folder) {
                // Valid UTF-8, so the key can be stored and is the same at the next scan.
                $key = mb_scrub(basename($directory) . '/' . basename($folder), 'UTF-8');
                try {
                    $module = InstalledModule::fromFolder($folder, $delivered);
                } catch (ModuleFolderException $e) {
                    $unused[$key] = $e->getMessage();
                    continue;
                }
                $found[$key] = $module;
                $current = $chosen[$module->package] ?? null;
                $wanted = $recorded[$module->package] ?? null;
                if ($current === null || (!$current->delivered && $wanted === $module->folder && $wanted !== $current->folder)) {
                    $chosen[$module->package] = $module;
                }
            }
        }

        $packages = [];
        foreach ($found as $key => $module) {
            $winner = $chosen[$module->package];
            if ($winner === $module) {
                $packages[$module->package] = $module;
            } else {
                $unused[$key] = sprintf(
                    $winner->delivered ? 'The package "%s" is delivered with the application.' : 'The package "%s" is there twice.',
                    $module->package
                );
            }
        }

        return [$packages, $unused];
    }

    /** @return list<string> */
    private function folders(string $directory): array
    {
        $names = is_dir($directory) ? (scandir($directory) ?: []) : [];
        sort($names);

        return array_values(array_map(
            static fn(string $name): string => $directory . '/' . $name,
            array_filter($names, static fn(string $name): bool => $name[0] !== '.' && is_dir($directory . '/' . $name))
        ));
    }
}
