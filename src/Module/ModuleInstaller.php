<?php

namespace Vereinshafen\Module;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Module\Model\InstalledModule;
use ZipArchive;

/**
 * Puts the module of an uploaded ZIP into the modules directory: a new module under its
 * id, a module that is already there into its own folder, replacing it.
 */
final readonly class ModuleInstaller
{
    private Filesystem $filesystem;

    public function __construct(
        #[Autowire('%vereinshafen.modules_directory%')]
        private string $modulesDirectory,
        private ModuleReader $reader,
        private EventDispatcherInterface $eventDispatcher
    ) {
        $this->filesystem = new Filesystem();
    }

    /**
     * @throws RefusedArchive and leaves the modules directory as it was
     */
    public function install(string $archivePath): InstalledModule
    {
        $zip = new ZipArchive();
        if ($zip->open($archivePath, ZipArchive::RDONLY) !== true) {
            throw new RefusedArchive(new TranslatableMessage('module.upload.no_zip'));
        }

        $unpackFolder = $this->modulesDirectory . '/.upload-' . bin2hex(random_bytes(8));
        try {
            $topFolder = $this->topFolder($zip);
            $this->filesystem->mkdir($unpackFolder);
            if (!$zip->extractTo($unpackFolder)) {
                throw new RefusedArchive(new TranslatableMessage('module.upload.no_zip'));
            }

            return $this->place($unpackFolder . '/' . $topFolder);
        } finally {
            $zip->close();
            $this->filesystem->remove($unpackFolder);
        }
    }

    /**
     * @return string the one top folder, after every name is checked
     */
    private function topFolder(ZipArchive $zip): string
    {
        $topFolders = [];
        for ($index = 0; $index < $zip->numFiles; ++$index) {
            $name = (string) $zip->getNameIndex($index);
            if (
                str_starts_with($name, '/')
                || str_contains($name, '\\')
                || in_array('..', explode('/', $name), true)
                || preg_match('/^[A-Za-z]:/', $name) === 1
            ) {
                throw new RefusedArchive(new TranslatableMessage('module.upload.path_leaves_folder'));
            }
            $topFolders[strstr($name, '/', true) ?: $name . '/'] = true;
        }

        $names = array_keys($topFolders);
        if (count($names) !== 1 || str_ends_with($names[0], '/')) {
            throw new RefusedArchive(new TranslatableMessage('module.upload.not_one_folder'));
        }

        return $names[0];
    }

    private function place(string $unpackedModule): InstalledModule
    {
        $module = $this->reader->readFolder($unpackedModule);
        if ($module instanceof TranslatableMessage) {
            throw new RefusedArchive($module);
        }
        if ($module->unfit !== null) {
            throw new RefusedArchive($module->unfit);
        }

        $target = null;
        foreach ($this->reader->modules() as $installed) {
            if ($installed->id === $module->id) {
                $target = $installed->folder;
            }
        }

        if ($target !== null) {
            // This request still runs with the container of the old version: its event listeners are
            // loaded now, while their class files are still there.
            $this->eventDispatcher->getListeners();
            $replaced = $this->modulesDirectory . '/.replaced-' . bin2hex(random_bytes(8));
            $this->filesystem->rename($target, $replaced);
            $this->filesystem->rename($unpackedModule, $target);
            $this->filesystem->remove($replaced);
        } else {
            $target = $this->modulesDirectory . '/' . $module->id;
            if (file_exists($target)) {
                $reason = new TranslatableMessage('module.upload.folder_taken', ['%folder%' => $module->id]);
                throw new RefusedArchive($reason);
            }
            $this->filesystem->rename($unpackedModule, $target);
        }

        $installed = $this->reader->readFolder($target);
        assert($installed instanceof InstalledModule);

        return $installed;
    }
}
