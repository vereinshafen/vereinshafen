<?php

namespace Vereinshafen\Core\Module;

/** Direct subfolders of both directories, links included; a directory that does not exist is empty. */
final class FolderModuleSource implements ModuleSourceInterface
{
    public function __construct(private readonly string $deliveredDir, private readonly string $copiedDir)
    {
    }

    public function packages(): array
    {
        return $this->scan()[0];
    }

    public function unused(): array
    {
        return $this->scan()[1];
    }

    /** @return array{array<string, InstalledModule>, array<string, string>} */
    private function scan(): array
    {
        $packages = [];
        $unused = [];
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
                if (isset($packages[$module->package])) {
                    $unused[$key] = sprintf(
                        $packages[$module->package]->delivered ? 'The package "%s" is delivered with the application.' : 'The package "%s" is there twice.',
                        $module->package
                    );
                    continue;
                }
                $packages[$module->package] = $module;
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
