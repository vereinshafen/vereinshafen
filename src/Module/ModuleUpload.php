<?php

namespace Vereinshafen\Core\Module;

use Composer\Semver\Semver;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use UnexpectedValueException;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Access\CoreRights;
use Vereinshafen\Core\Kernel;
use Vereinshafen\Core\Version;
use ZipArchive;

/**
 * Takes a ZIP archive into <data dir>/modules/<id>: it is unpacked and checked in <data dir>/run/upload-<random>/,
 * and only a usable module is renamed into place, under the lock of modules.json, replacing the folders of the
 * same package. Afterwards ModuleIntake::look() registers it (switched off) or starts the take-over of a running one.
 */
#[Autoconfigure(public: true)]
final class ModuleUpload
{
    public const int MAX_ENTRIES = 20000;
    public const int MAX_UNPACKED_BYTES = 200 * 1024 * 1024;

    private const int STAGING_MAX_AGE = 3600;

    public function __construct(
        private readonly Actor $actor,
        #[Autowire(service: 'kernel')]
        private readonly Kernel $kernel,
        private readonly ModuleStateFile $stateFile,
        private readonly ModuleProcess $process,
        private readonly ModuleIntake $intake,
        private readonly ModuleTexts $texts,
    ) {
    }

    /** @throws ModuleUploadRefusedException */
    public function upload(string $archivePath): ModuleUploadResult
    {
        $this->actor->require(CoreRights::MODULES_MANAGE);
        $filesystem = new Filesystem();
        $run = $this->kernel->dataDir() . '/run';
        $this->removeOldStaging($run, $filesystem);

        $zip = new ZipArchive();
        if (!is_file($archivePath) || $zip->open($archivePath) !== true) {
            throw new ModuleUploadRefusedException('module.upload.refused.not_zip');
        }
        $staging = $run . '/upload-' . bin2hex(random_bytes(8));
        try {
            $skip = $this->checkEntries($zip);
            $filesystem->mkdir($staging, 0775);
            $this->extract($zip, $skip, $staging);
            $zip->close();

            $root = $this->moduleRoot($staging);
            $this->checkComposer($root);
            try {
                $package = InstalledModule::fromFolder($root);
                $description = $this->process->describe($package);
            } catch (ModuleFolderException|ModuleCheckFailedException) {
                throw new ModuleUploadRefusedException('module.upload.refused.manifest');
            }
            $this->checkFit($package);

            return $this->putInPlace($root, $package, $description, $filesystem, $run);
        } finally {
            $filesystem->remove($staging);
        }
    }

    private function removeOldStaging(string $run, Filesystem $filesystem): void
    {
        foreach (glob($run . '/upload-*', GLOB_ONLYDIR) ?: [] as $folder) {
            if (filemtime($folder) < time() - self::STAGING_MAX_AGE) {
                $filesystem->remove($folder);
            }
        }
    }

    /** @return array<int, true> indexes of the entries that are macOS leftovers */
    private function checkEntries(ZipArchive $zip): array
    {
        if ($zip->numFiles > self::MAX_ENTRIES) {
            throw new ModuleUploadRefusedException('module.upload.refused.too_many_files');
        }
        $skip = [];
        $unpacked = 0;
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $stat = $zip->statIndex($i);
            if ($stat === false) {
                throw new ModuleUploadRefusedException('module.upload.refused.not_zip');
            }
            $name = $stat['name'];
            $opsys = 0;
            $attributes = 0;
            $zip->getExternalAttributesIndex($i, $opsys, $attributes);
            if (
                $name === '' || $name[0] === '/' || str_contains($name, '\\') || str_contains($name, "\0") || preg_match('/^[A-Za-z]:/', $name) === 1
                || in_array('..', explode('/', $name), true)
                || ($opsys === ZipArchive::OPSYS_UNIX && (($attributes >> 16) & 0170000) === 0120000)
            ) {
                throw new ModuleUploadRefusedException('module.upload.refused.path', ['%name%' => mb_scrub($name, 'UTF-8')]);
            }
            $unpacked += $stat['size'];
            if ($unpacked > self::MAX_UNPACKED_BYTES) {
                throw new ModuleUploadRefusedException('module.upload.refused.too_large');
            }
            $parts = explode('/', rtrim($name, '/'));
            if ($parts[0] === '__MACOSX' || str_starts_with(end($parts), '._') || end($parts) === '.DS_Store') {
                $skip[$i] = true;
            }
        }

        return $skip;
    }

    /** @param array<int, true> $skip */
    private function extract(ZipArchive $zip, array $skip, string $staging): void
    {
        $budget = self::MAX_UNPACKED_BYTES;
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $name = (string) $zip->getNameIndex($i);
            if (isset($skip[$i])) {
                continue;
            }
            $target = $staging . '/' . $name;
            if (str_ends_with($name, '/')) {
                @mkdir($target, 0775, true);

                continue;
            }
            @mkdir(dirname($target), 0775, true);
            $in = $zip->getStream($name);
            $out = fopen($target, 'wb');
            if ($in === false || $out === false) {
                throw new ModuleUploadRefusedException('module.upload.refused.not_zip');
            }
            $copied = stream_copy_to_stream($in, $out, $budget + 1);
            fclose($in);
            fclose($out);
            $budget -= (int) $copied;
            if ($budget < 0) {
                throw new ModuleUploadRefusedException('module.upload.refused.too_large');
            }
        }
    }

    /** The staging folder itself when composer.json lies in it, otherwise its one folder. */
    private function moduleRoot(string $staging): string
    {
        if (is_file($staging . '/composer.json')) {
            return $staging;
        }
        $items = array_values(array_diff(scandir($staging) ?: [], ['.', '..']));
        if (count($items) > 1) {
            throw new ModuleUploadRefusedException('module.upload.refused.several_modules');
        }
        if (count($items) === 1 && is_dir($staging . '/' . $items[0])) {
            return $staging . '/' . $items[0];
        }

        throw new ModuleUploadRefusedException('module.upload.refused.no_composer');
    }

    /** The reasons InstalledModule::fromFolder() would refuse for, each with a text of its own. */
    private function checkComposer(string $root): void
    {
        $json = @file_get_contents($root . '/composer.json');
        if ($json === false) {
            throw new ModuleUploadRefusedException('module.upload.refused.no_composer');
        }
        $composer = json_decode($json, true);
        if (!is_array($composer)) {
            throw new ModuleUploadRefusedException('module.upload.refused.invalid_json');
        }
        if (!is_string($composer['name'] ?? null) || $composer['name'] === '') {
            throw new ModuleUploadRefusedException('module.upload.refused.no_name');
        }
        if (($composer['type'] ?? null) !== 'vereinshafen-module') {
            throw new ModuleUploadRefusedException('module.upload.refused.wrong_type');
        }
        $extra = $composer['extra'] ?? null;
        $vereinshafen = is_array($extra) ? ($extra['vereinshafen'] ?? null) : null;
        $manifest = is_array($vereinshafen) ? ($vereinshafen['module'] ?? null) : null;
        if (!is_string($manifest) || $manifest === '') {
            throw new ModuleUploadRefusedException('module.upload.refused.no_manifest');
        }
    }

    private function checkFit(InstalledModule $package): void
    {
        if ($package->misfit() === null) {
            return;
        }
        $problem = $package->sourcesProblem();
        if ($problem !== null) {
            throw new ModuleUploadRefusedException('module.upload.refused.sources', ['%reason%' => $problem]);
        }
        $range = $package->requiresCore;
        if ($range === null) {
            throw new ModuleUploadRefusedException('module.upload.refused.misfit_unstated');
        }
        if (!is_string($range) || trim($range) === '' || !$this->validRange($range)) {
            throw new ModuleUploadRefusedException('module.upload.refused.misfit_invalid');
        }

        throw new ModuleUploadRefusedException('module.upload.refused.misfit', ['%range%' => $range, '%version%' => Version::CURRENT]);
    }

    private function validRange(string $range): bool
    {
        try {
            Semver::satisfies(Version::CURRENT, $range);

            return true;
        } catch (UnexpectedValueException) {
            return false;
        }
    }

    private function putInPlace(string $root, InstalledModule $package, ModuleDescription $description, Filesystem $filesystem, string $run): ModuleUploadResult
    {
        $id = $description->id;
        $modules = $this->kernel->dataDir() . '/modules';
        $replaced = $this->stateFile->exclusive(function () use ($root, $package, $id, $filesystem, $run, $modules): bool {
            $state = $this->stateFile->read();
            $core = [];
            $corePackages = [];
            foreach (glob($this->kernel->getProjectDir() . '/core-modules/*', GLOB_ONLYDIR) ?: [] as $folder) {
                try {
                    $corePackages[] = InstalledModule::fromFolder($folder, true)->package;
                } catch (ModuleFolderException) {
                    continue;
                }
                $core[] = basename($folder);
            }
            if (in_array($package->package, $corePackages, true)) {
                throw new ModuleUploadRefusedException('module.upload.refused.core_module');
            }
            foreach ($state->modules as $entryId => $entry) {
                if (in_array($entry->package, $corePackages, true)) {
                    $core[] = $entryId;
                }
            }
            if (in_array($id, $core, true)) {
                throw new ModuleUploadRefusedException('module.upload.refused.core_module');
            }
            $taken = [];
            foreach ($state->modules as $entryId => $entry) {
                if ($entry->package !== $package->package) {
                    $taken[] = $entryId;
                }
            }
            $refusal = ModuleId::refusal($id, $taken);
            if ($refusal !== null) {
                $valid = preg_match('/^[a-z][a-z0-9_]*$/', $id) === 1 && !str_contains($id, '__') && !str_ends_with($id, '_');
                $reason = !$valid ? 'id_invalid' : (in_array($id, $taken, true) ? 'id_taken' : 'id_reserved');

                throw new ModuleUploadRefusedException('module.upload.refused.' . $reason, ['%id%' => $id]);
            }

            $same = [];
            foreach (is_dir($modules) ? (scandir($modules) ?: []) : [] as $name) {
                if ($name === '.' || $name === '..') {
                    continue;
                }
                try {
                    $found = InstalledModule::fromFolder($modules . '/' . $name)->package;
                } catch (ModuleFolderException) {
                    $found = null;
                }
                if ($found === $package->package) {
                    $same[] = $name;
                } elseif ($name === $id) {
                    throw new ModuleUploadRefusedException('module.upload.refused.id_taken', ['%id%' => $id]);
                }
            }

            $filesystem->mkdir($run, 0775);
            $removed = [];
            foreach ($same as $name) {
                $away = $run . '/removed-' . bin2hex(random_bytes(8));
                $filesystem->rename($modules . '/' . $name, $away);
                $removed[] = $away;
            }
            $filesystem->mkdir($modules, 0775);
            $filesystem->rename($root, $modules . '/' . $id);
            $filesystem->remove($removed);

            return $same !== [];
        });

        $state = $this->intake->look();
        $entry = $state->modules[$id] ?? null;
        $name = $entry === null ? $id : $this->texts->of($entry, $modules . '/' . $id)[0];

        return new ModuleUploadResult($id, $name, $package->version, $replaced);
    }
}
