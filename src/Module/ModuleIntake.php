<?php

namespace Vereinshafen\Core\Module;

use Exception;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\Finder\Finder;

/**
 * The one service that takes module folders in, for the module page and the update.
 * An unchanged fingerprint costs nothing more; a changed one with the same reference only stores the fingerprint;
 * otherwise the manifest is read in a child process. The stored fingerprint is the one from before the reading,
 * so files that arrive meanwhile are seen next time. A folder that cannot be read is in `rejected` (a registered
 * module becomes faulty) and is not read again until it changes.
 */
#[Autoconfigure(public: true)]
final class ModuleIntake
{
    public function __construct(
        private readonly ModuleSourceInterface $source,
        private readonly ModuleStateFile $stateFile,
        private readonly ModuleProcess $process,
        private readonly ModuleTakeOverStart $takeOver,
    ) {
    }

    /**
     * For the page: new folders, changed ones that are switched off, removed ones. A switched-on module whose folder
     * changed or came back keeps its stored fingerprint and its take-over is started. Takes the lock, for at most 2 s, only when
     * something changed; if an update or a switch holds it, the known state is returned. Never throws for a folder.
     */
    // @phpstan-ignore vereinshafen.unaskedWrite (noting the state of the module folders is no change of a person, it only follows the folders on disk)
    public function look(): ModuleState
    {
        $state = $this->stateFile->read();
        try {
            $packages = $this->source->packages($state);
            $unused = $this->source->unused($state);
            $prints = $this->fingerprints($packages);
            if (!$this->stale($state, $packages, $unused, $prints)) {
                $this->startTakeOver($state, $packages, $prints);

                return $state;
            }

            $next = $this->stateFile->exclusive(function () use ($packages, $unused, $prints): ModuleState {
                $current = $this->stateFile->read();
                $lines = [];
                $next = $this->takeIn($current, $packages, $unused, $prints, false, $lines);
                if ($next != $current) {
                    $this->stateFile->write($next);
                }

                return $next;
            }, 2.0);
            $this->startTakeOver($next, $packages, $prints);

            return $next;
        } catch (Exception) {
            // Also a locked file: the known state is shown.
            return $state;
        }
    }

    /**
     * For the update, which holds the lock and checks the set afterwards: everything.
     *
     * @param list<string> $lines
     */
    public function takeAll(ModuleState $state, array &$lines): ModuleState
    {
        foreach ($this->source->brokenCore() as $folder => $reason) {
            throw new CoreModuleBrokenException(sprintf('The core module folder "%s" has no usable composer.json: %s', $folder, $reason));
        }
        $packages = $this->source->packages($state);
        $state = $this->takeCore($state, $packages, $lines);

        return $this->takeIn($state, $packages, $this->source->unused($state), $this->fingerprints($packages), true, $lines);
    }

    /**
     * A core module is always stored switched on, with folder, reference and description; a stored fault is cleared.
     *
     * @param array<string, InstalledModule> $packages
     * @param list<string>                   $lines
     *
     * @throws CoreModuleBrokenException
     */
    private function takeCore(ModuleState $state, array $packages, array &$lines): ModuleState
    {
        foreach ($packages as $name => $package) {
            if (!$package->delivered) {
                continue;
            }
            $entry = $this->entryOf($state, $name);
            try {
                $reference = $this->reference($package);
                $description = $this->process->describe($package);
            } catch (ModuleFolderException|ModuleCheckFailedException $e) {
                throw new CoreModuleBrokenException(sprintf('The core module "%s" cannot be taken in: %s', $name, $e->getMessage()), 0, $e);
            }
            if ($entry !== null && $entry->id !== $description->id) {
                throw new CoreModuleBrokenException(sprintf('The core module "%s" cannot be taken in: its id changed from "%s" to "%s".', $name, $entry->id, $description->id));
            }
            if ($entry === null || $entry->reference !== $reference) {
                $lines[] = sprintf('Core module "%s" is on (version %s).', $description->id, $description->version);
            }
            $state = $state->with($this->entryFor($description, $package, $reference, $entry)->switched(true)->asMissing(false));
        }

        return $state;
    }

    /**
     * For switching on, under the lock: this folder as it is now.
     *
     * @throws ModuleCheckFailedException
     */
    public function take(ModuleState $state, string $id): ModuleState
    {
        $entry = $state->modules[$id] ?? throw new ModuleCheckFailedException(sprintf('There is no module "%s".', $id));
        $package = $this->source->packages($state)[$entry->package] ?? throw new ModuleCheckFailedException(sprintf('The folder of the package "%s" is not there.', $entry->package));
        $print = $this->fingerprint($package);
        try {
            $reference = $this->reference($package);
        } catch (ModuleFolderException $e) {
            throw new ModuleCheckFailedException($e->getMessage(), 0, $e);
        }
        $misfit = $package->misfit();
        if ($misfit !== null) {
            throw new ModuleCheckFailedException($misfit);
        }
        $description = $this->process->describe($package);
        if ($description->id !== $id) {
            throw new ModuleCheckFailedException(sprintf('The manifest names the id "%s", not "%s".', $description->id, $id));
        }
        if ($entry->reference !== $reference) {
            [, $print] = $this->touchAndPrint($package, $print);
        }
        $entry = $this->entryFor($description, $package, $reference, $entry);

        return $state->with($entry->asMissing(false))->withSeen($print === '' ? $state->seen : [...$state->seen, $entry->package => $print]);
    }

    /** @return list<string> ids of switched-on modules whose reference differs between the two states or whose folder came back */
    public static function changed(ModuleState $before, ModuleState $after): array
    {
        $ids = [];
        foreach ($after->modules as $id => $entry) {
            $old = $before->modules[$id] ?? null;
            if ($old !== null && $old->enabled && $entry->enabled && !$entry->missing && ($old->missing || $old->reference !== $entry->reference)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * Starts the take-over of switched-on modules whose folder changed or came back; failed ones are left to the retry.
     *
     * @param array<string, InstalledModule> $packages
     * @param array<string, string>          $prints
     */
    private function startTakeOver(ModuleState $state, array $packages, array $prints): void
    {
        $ids = [];
        foreach ($state->modules as $id => $entry) {
            $package = $packages[$entry->package] ?? null;
            if ($package === null || !$entry->enabled || $entry->faulty !== null || $package->delivered) {
                continue;
            }
            if ($entry->missing || !$entry->livesIn($package) || ($state->seen[$entry->package] ?? null) !== ($prints[$entry->package] ?? null)) {
                $ids[] = (string) $id;
            }
        }
        if ($ids !== []) {
            $this->takeOver->start($ids);
        }
    }

    /**
     * @param array<string, InstalledModule> $packages
     *
     * @return array<string, string> package => fingerprint, '' where the folder cannot be read
     */
    private function fingerprints(array $packages): array
    {
        $prints = [];
        foreach ($packages as $name => $package) {
            if (!$package->delivered) {
                $prints[$name] = $this->fingerprint($package);
            }
        }

        return $prints;
    }

    private function fingerprint(InstalledModule $package): string
    {
        try {
            return $package->fingerprint();
        } catch (RuntimeException|InvalidArgumentException) {
            return '';
        }
    }

    /** @throws ModuleFolderException */
    private function reference(InstalledModule $package): string
    {
        try {
            return $package->reference();
        } catch (RuntimeException|InvalidArgumentException $e) {
            throw new ModuleFolderException(sprintf('The files of the folder cannot be read: %s', $e->getMessage()), 0, $e);
        }
    }

    /**
     * Whether looking would change something; reads no file contents.
     *
     * @param array<string, InstalledModule> $packages
     * @param array<string, string>          $unused
     * @param array<string, string>          $prints
     */
    private function stale(ModuleState $state, array $packages, array $unused, array $prints): bool
    {
        if ($state->rejected != $unused + array_intersect_key($state->rejected, $packages)) {
            return true;
        }
        if (array_diff_key($state->seen, $packages) !== []) {
            return true;
        }
        foreach ($state->modules as $entry) {
            if (!$entry->missing && !$entry->livesIn($packages[$entry->package] ?? null)) {
                return true;
            }
        }
        foreach ($packages as $name => $package) {
            if ($package->delivered) {
                continue;
            }
            $entry = $this->entryOf($state, $name);
            $seen = $state->seen[$name] ?? null;
            if ($entry !== null && $entry->enabled) {
                if (($seen === null && !$entry->missing) || ($entry->folder === '' && $seen === $prints[$name] && !$entry->missing)) {
                    return true;
                }
                continue;
            }
            if ($prints[$name] === '') {
                if (!isset($state->rejected[$name]) && ($entry === null || $entry->faulty === null)) {
                    return true;
                }
                continue;
            }
            if ($seen !== $prints[$name] || $entry?->missing === true || ($entry !== null && $entry->folder !== $package->folder) || ($entry === null && !isset($state->rejected[$name]))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, InstalledModule> $packages
     * @param array<string, string>          $unused
     * @param array<string, string>          $prints
     * @param list<string>                   $lines
     */
    private function takeIn(ModuleState $state, array $packages, array $unused, array $prints, bool $all, array &$lines): ModuleState
    {
        $seen = $state->seen;
        $rejected = [];
        foreach ($packages as $name => $package) {
            if ($package->delivered) {
                continue;
            }
            $print = $prints[$name];
            $entry = $this->entryOf($state, $name);

            if (!$all && $entry !== null && $entry->enabled) {
                // Taken over by a click; a stored fingerprint and folder only where nothing changed.
                if ($print !== '' && $entry->livesIn($package) && !$entry->missing) {
                    if (!isset($seen[$name]) && $this->sameReference($package, $entry)) {
                        $seen[$name] = $print;
                        $state = $state->with($entry->inFolder($package->folder));
                    } elseif (($seen[$name] ?? null) === $print && $entry->folder === '') {
                        $state = $state->with($entry->inFolder($package->folder));
                    }
                }
                continue;
            }
            $unchanged = $print !== '' && ($seen[$name] ?? null) === $print && $entry?->missing !== true && ($entry === null || $entry->livesIn($package));
            if ($unchanged && ($entry === null ? (!$all && isset($state->rejected[$name])) : (!$all || ($entry->faulty === null && $package->misfit() === null)))) {
                if ($entry === null) {
                    $rejected[$name] = $state->rejected[$name];
                } elseif ($entry->folder !== $package->folder) {
                    $state = $state->with($entry->inFolder($package->folder));
                }
                continue;
            }

            if ($print === '') {
                $this->refuse($state, $rejected, $lines, $name, $entry, $package->folder, 'The files of the folder cannot be read.');
                continue;
            }
            // Once, before the manifest is read: files that arrive meanwhile are not counted as read.
            try {
                $reference = $this->reference($package);
            } catch (ModuleFolderException $e) {
                $seen[$name] = $print;
                $this->refuse($state, $rejected, $lines, $name, $entry, $package->folder, $e->getMessage());
                continue;
            }
            $misfit = $package->misfit();
            if ($entry !== null && $entry->reference === $reference) {
                $entry = $entry->asMissing(false)->inFolder($package->folder);
                if ($misfit !== null && $entry->faulty !== $misfit) {
                    $entry = $entry->asFaulty($misfit);
                    $lines[] = sprintf('%s: %s', $name, $misfit);
                }
                $state = $state->with($entry);
                $seen[$name] = $print;
                continue;
            }
            try {
                $description = $this->process->describe($package);
            } catch (ModuleCheckFailedException $e) {
                $seen[$name] = $print;
                $this->refuse($state, $rejected, $lines, $name, $entry, $package->folder, $misfit ?? $e->getMessage());
                continue;
            }
            $seen[$name] = $print;
            if ($entry !== null && $entry->id !== $description->id) {
                $this->refuse($state, $rejected, $lines, $name, $entry, $package->folder, sprintf('The id of the module changed from "%s" to "%s".', $entry->id, $description->id));
                continue;
            }
            if ($entry === null) {
                $reason = ModuleId::refusal($description->id, array_keys($state->modules));
                if ($reason !== null) {
                    $rejected[$name] = $reason;
                    $lines[] = sprintf('%s: %s', $name, $reason);
                    continue;
                }
                $lines[] = sprintf('Module "%s" registered (switched off).', $description->id);
            } else {
                [$touched, $print] = $this->touchAndPrint($package, $print);
                $seen[$name] = $print;
                if (!$touched) {
                    $lines[] = sprintf('Some files of "%s" belong to another user and could not be refreshed: restart the application so that running processes load the new code.', $name);
                }
                $lines[] = sprintf('Module "%s" changed to version %s.', $description->id, $description->version);
            }
            $entry = $this->entryFor($description, $package, $reference, $entry);
            if ($misfit !== null) {
                $entry = $entry->asFaulty($misfit);
                $lines[] = sprintf('%s: %s', $name, $misfit);
            }
            $state = $state->with($entry);
        }

        foreach ($state->modules as $entry) {
            if (!$entry->missing && !$entry->livesIn($packages[$entry->package] ?? null)) {
                $state = $state->with($entry->asMissing(true));
                $lines[] = sprintf('Module "%s" is missing: its folder is not there.', $entry->id);
            }
        }

        return $state->withRejected($rejected + $unused)->withSeen(array_intersect_key($seen, $packages));
    }

    /**
     * A registered module becomes faulty, a new package is rejected.
     *
     * @param array<string, string> $rejected
     * @param list<string>          $lines
     */
    private function refuse(ModuleState &$state, array &$rejected, array &$lines, string $name, ?ModuleEntry $entry, string $folder, string $message): void
    {
        if ($entry !== null) {
            $state = $state->with($entry->asFaulty($message)->asMissing(false)->inFolder($folder));
        } else {
            $rejected[$name] = $message;
        }
        $lines[] = sprintf('%s: %s', $name, $message);
    }

    private function entryFor(ModuleDescription $description, InstalledModule $package, string $reference, ?ModuleEntry $old): ModuleEntry
    {
        return (new ModuleEntry(
            $description->id,
            $package->package,
            $package->manifest,
            $description->bundle,
            $description->version,
            $reference,
            $old !== null && $old->enabled,
            folder: $package->folder,
        ))->described($description);
    }

    private function sameReference(InstalledModule $package, ModuleEntry $entry): bool
    {
        try {
            return $this->reference($package) === $entry->reference;
        } catch (ModuleFolderException) {
            return false;
        }
    }

    private function entryOf(ModuleState $state, string $package): ?ModuleEntry
    {
        foreach ($state->modules as $entry) {
            if ($entry->package === $package) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * Touches the files; the fingerprint after that replaces the old one only if the folder still had the old one just before.
     *
     * @return array{bool, string} whether every file could be touched, the fingerprint to store
     */
    private function touchAndPrint(InstalledModule $package, string $print): array
    {
        $unchanged = $print !== '' && $this->fingerprint($package) === $print;
        $touched = $this->touchPhpFiles($package->path);

        return [$touched, $unchanged ? $this->fingerprint($package) : $print];
    }

    /**
     * The files get the current time, so running requests do not keep the old code; a web request also
     * invalidates them in opcache (E23, E26).
     *
     * @return bool false when a file belongs to another user and cannot be touched
     */
    private function touchPhpFiles(string $path): bool
    {
        $all = true;
        try {
            foreach ((new Finder())->files()->in($path)->name('*.php') as $file) {
                $all = @touch($file->getPathname()) && $all;
                if (PHP_SAPI !== 'cli' && function_exists('opcache_invalidate')) {
                    @opcache_invalidate($file->getPathname(), true);
                }
            }
        } catch (RuntimeException|InvalidArgumentException) {
            return false;
        }

        return $all;
    }
}
