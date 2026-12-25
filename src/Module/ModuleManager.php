<?php

namespace Vereinshafen\Core\Module;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Access\CoreRights;
use Vereinshafen\Core\Kernel;

/** Lists modules and switches them on and off. */
final class ModuleManager
{
    public function __construct(
        private readonly Actor $actor,
        private readonly ModuleStateFile $stateFile,
        private readonly ModuleSourceInterface $source,
        private readonly ModuleProcess $process,
        private readonly ModuleIntake $intake,
        private readonly ModuleCache $cache,
        private readonly ModuleTexts $texts,
        private readonly ModuleUninstall $uninstall,
        #[Autowire(service: 'kernel')]
        private readonly Kernel $kernel,
    ) {
    }

    /** @return list<ModuleStatus> by name */
    public function all(): array
    {
        $state = $this->stateFile->read();
        $packages = $this->source->packages($state);
        $state = CoreModules::forceOn($state, $packages);
        $running = $this->running($state, $packages);
        $queued = ModuleHold::queued($this->kernel->dataDir());

        $statuses = [];
        foreach ($state->modules as $entry) {
            if ($this->isCore($entry, $packages)) {
                continue;
            }
            $statuses[] = $this->status($entry, $state, $packages, $running, in_array($entry->id, $queued, true));
        }
        foreach ($state->rejected as $package => $why) {
            $statuses[] = new ModuleStatus(null, $package, $package, '', '', ModuleCondition::Faulty, $why, false, [], [], []);
        }
        usort($statuses, static fn(ModuleStatus $a, ModuleStatus $b): int => strcasecmp($a->name, $b->name));

        return $statuses;
    }

    /**
     * The folder is taken in again, then checked, migrated and (in production, with an assets folder) its assets
     * compiled before the new state is written; a failure of any of them marks the module faulty. A module whose folder is not there is left as it is (condition Missing).
     *
     * @throws ModuleNotFoundException|ModuleDependencyException|CoreModuleSwitchException|ModuleRunDue
     */
    public function enable(string $id): ModuleStatus
    {
        $this->actor->require(CoreRights::MODULES_MANAGE);
        $this->refuseCore($id);
        if (in_array($id, ModuleHold::queued($this->kernel->dataDir()), true)) {
            // Being taken over: the switch waits for the take-over, the status shows it as it is.
            return $this->statusOf($id);
        }

        $this->change(function (ModuleState $state) use ($id): ModuleState {
            $entry = $this->entry($state, $id);
            $installed = $this->source->packages($state)[$entry->package] ?? null;
            if ($installed === null) {
                return $state;
            }

            // The folder as it is now (also a changed or returned one of a module that is on) replaces the description.
            try {
                $state = $this->intake->take($state, $id);
                $entry = $this->entry($state, $id);
            } catch (ModuleCheckFailedException $e) {
                return $this->failed($state, $entry->inFolder($installed->folder), $e->getMessage());
            }

            $packages = $this->source->packages($state);
            $running = $this->running(CoreModules::forceOn($state, $packages), $packages);
            $blocked = [];
            foreach ($entry->requires as $required) {
                if (!isset($running[$required])) {
                    $blocked[] = $this->nameOf($state, $required);
                }
            }
            if ($blocked !== []) {
                throw new ModuleDependencyException(sprintf('"%s" needs %s switched on and running first.', $this->nameOf($state, $id), implode(', ', $blocked)), $blocked);
            }

            $candidate = $state->with($entry->switched(true));
            $trial = $this->leftOut($candidate, $id);
            $assets = $this->kernel->getEnvironment() === 'prod' && is_dir($installed->path . '/assets');
            try {
                $this->process->check($trial);
                try {
                    $this->process->migrate($trial, $id);
                } catch (ModuleCheckFailedException $e) {
                    $this->cache->discard($this->kernel->cacheDirFor($trial));

                    throw $e;
                }
                if ($assets) {
                    try {
                        $this->process->compileAssets($trial);
                    } catch (ModuleCheckFailedException $e) {
                        $this->cache->discard($this->kernel->cacheDirFor($trial));

                        throw $e;
                    }
                }
            } catch (ModuleCheckFailedException $e) {
                return $this->failed($state, $entry, $e->getMessage());
            }

            return $candidate;
        });

        return $this->statusOf($id);
    }

    /**
     * The directory of the new set is warmed first when it does not exist; if that fails, the module is switched off all the same.
     *
     * @throws ModuleNotFoundException|ModuleDependencyException|CoreModuleSwitchException|ModuleRunDue
     */
    public function disable(string $id): ModuleStatus
    {
        $this->actor->require(CoreRights::MODULES_MANAGE);
        $this->refuseCore($id);
        if (in_array($id, ModuleHold::queued($this->kernel->dataDir()), true)) {
            // Being taken over: the switch waits for the take-over, the status shows it as it is.
            return $this->statusOf($id);
        }

        $this->change(function (ModuleState $state) use ($id): ModuleState {
            $entry = $this->entry($state, $id);
            $needing = $this->neededBy($state, $id);
            if ($needing !== []) {
                throw new ModuleDependencyException(sprintf('"%s" is needed by %s; switch them off first.', $this->nameOf($state, $id), implode(', ', $needing)), $needing);
            }

            $candidate = $state->with($entry->switched(false));
            $trial = $this->leftOut($candidate, $id);
            if (!is_dir($this->kernel->cacheDirFor($trial))) {
                try {
                    $this->process->check($trial);
                } catch (ModuleCheckFailedException) {
                }
            }

            return $candidate;
        });

        return $this->statusOf($id);
    }

    /**
     * @throws ModuleNotFoundException|CoreModuleSwitchException|ModuleRunningException|ModuleDependencyException names = the installed modules that require it
     */
    public function uninstallPreview(string $id): ModuleUninstallPreview
    {
        $this->refuseCore($id);
        $state = $this->stateFile->read();
        $entry = $this->uninstallable($state, $id);

        return $this->uninstall->preview($id, $this->nameOf($state, $id), $entry->package);
    }

    /**
     * Under the lock: tables, the rows the core keeps, stored files, folders, then the entry in modules.json. Repeating it after an interruption finishes the rest. Refuses as uninstallPreview() does (inside the lock, with ModuleNotFoundException, ModuleRunningException and ModuleDependencyException).
     *
     * @throws CoreModuleSwitchException
     */
    public function uninstall(string $id): void
    {
        $this->actor->require(CoreRights::MODULES_MANAGE);
        $this->refuseCore($id);
        $this->stateFile->exclusive(function () use ($id): void {
            $old = $this->stateFile->read();
            $entry = $this->uninstallable($old, $id);
            $this->uninstall->run($id, $entry->package);

            $modules = $old->modules;
            unset($modules[$id]);
            $seen = $old->seen;
            unset($seen[$entry->package]);
            $this->stateFile->write(new ModuleState($modules, $old->rejected, $seen));
            $this->cache->retire($this->kernel->cacheDirFor($old));
        });
    }

    /** @throws ModuleNotFoundException|ModuleRunningException|ModuleDependencyException */
    private function uninstallable(ModuleState $state, string $id): ModuleEntry
    {
        $entry = $this->entry($state, $id);
        $packages = $this->source->packages($state);
        $forced = CoreModules::forceOn($state, $packages);
        $status = $this->status($entry, $state, $packages, $this->running($forced, $packages), in_array($id, ModuleHold::queued($this->kernel->dataDir()), true));
        if (in_array($status->condition, [ModuleCondition::On, ModuleCondition::Paused, ModuleCondition::TakingOver], true)) {
            throw new ModuleRunningException($status->name);
        }
        $needing = [];
        foreach ($state->modules as $other) {
            if ($other->id !== $id && in_array($id, $other->requires, true)) {
                $needing[] = $this->nameOf($state, $other->id);
            }
        }
        if ($needing !== []) {
            throw new ModuleDependencyException(sprintf('"%s" is needed by %s; uninstall or remove them first.', $status->name, implode(', ', $needing)), $needing);
        }

        return $entry;
    }

    /** The set a trial runs with: modules that are queued or held are missing in it, as the kernel starts them: they run no code of a changed folder. */
    private function leftOut(ModuleState $state, string $id): ModuleState
    {
        foreach ([...ModuleHold::queued($this->kernel->dataDir()), ...$this->kernel->heldModules()] as $other) {
            if ($other !== $id && isset($state->modules[$other])) {
                $state = $state->with($state->modules[$other]->asMissing(true));
            }
        }

        return $state;
    }

    /**
     * A step failed: the module is faulty, no longer missing. The set without it may go live now (it did run
     * with the module), so its cache directory is warmed first when it does not exist; if that fails as well, the
     * state is written all the same and the message says so.
     */
    private function failed(ModuleState $state, ModuleEntry $entry, string $message): ModuleState
    {
        $result = $state->with($entry->asFaulty($message)->asMissing(false));
        $trial = $this->leftOut($result, $entry->id);
        if (!is_dir($this->kernel->cacheDirFor($trial))) {
            try {
                $this->process->check($trial);
            } catch (ModuleCheckFailedException $e) {
                $result = $state->with($entry->asFaulty(sprintf('%s (The set without the module could not be prepared either: %s)', $message, $e->getMessage()))->asMissing(false));
            }
        }

        return $result;
    }

    /** @param array<string, InstalledModule> $packages */
    private function isCore(ModuleEntry $entry, array $packages): bool
    {
        return ($packages[$entry->package] ?? null)?->delivered === true;
    }

    /** @throws CoreModuleSwitchException */
    private function refuseCore(string $id): void
    {
        $state = $this->stateFile->read();
        $packages = $this->source->packages($state);
        $forced = CoreModules::forceOn($state, $packages);
        $entry = $forced->modules[$id] ?? null;
        if ($entry !== null && $this->isCore($entry, $packages)) {
            throw new CoreModuleSwitchException($this->nameOf($forced, $id));
        }
    }

    /** @param callable(ModuleState): ModuleState $change */
    private function change(callable $change): void
    {
        $this->stateFile->exclusive(function () use ($change): void {
            $old = $this->stateFile->read();
            $this->stateFile->write($change($old));
            // Written first: the old directory is then no longer live, also when it is the one of the calling kernel.
            $this->cache->retire($this->kernel->cacheDirFor($old));
        });
    }

    private function statusOf(string $id): ModuleStatus
    {
        foreach ($this->all() as $status) {
            if ($status->id === $id) {
                return $status;
            }
        }

        throw new ModuleNotFoundException(sprintf('There is no module "%s".', $id));
    }

    private function entry(ModuleState $state, string $id): ModuleEntry
    {
        return $state->modules[$id] ?? throw new ModuleNotFoundException(sprintf('There is no module "%s".', $id));
    }

    private function nameOf(ModuleState $state, string $id): string
    {
        $entry = $state->modules[$id] ?? null;
        if ($entry === null) {
            return $id;
        }

        return $this->texts->of($entry, ($this->source->packages($state)[$entry->package] ?? null)?->path)[0];
    }

    /** @return list<string> names of the switched-on modules that require $id */
    private function neededBy(ModuleState $state, string $id): array
    {
        $names = [];
        foreach ($state->modules as $other) {
            if ($other->enabled && $other->id !== $id && in_array($id, $other->requires, true)) {
                $names[] = $this->nameOf($state, $other->id);
            }
        }

        return $names;
    }

    /**
     * The modules that run: switched on, not faulty, installed, every required one running. Reads only the state.
     *
     * @param array<string, InstalledModule> $packages
     *
     * @return array<string, ModuleEntry>
     */
    private function running(ModuleState $state, array $packages): array
    {
        $left = [...ModuleHold::queued($this->kernel->dataDir()), ...$this->kernel->heldModules()];
        $running = array_filter(
            $state->modules,
            static fn(ModuleEntry $entry): bool => $entry->enabled && $entry->faulty === null && !$entry->missing && !in_array($entry->id, $left, true) && $entry->livesIn($packages[$entry->package] ?? null)
        );
        do {
            $removed = false;
            foreach ($running as $id => $entry) {
                if (array_diff($entry->requires, array_keys($running)) !== []) {
                    unset($running[$id]);
                    $removed = true;
                }
            }
        } while ($removed);

        return $running;
    }

    /**
     * @param array<string, InstalledModule> $packages
     * @param array<string, ModuleEntry>     $running
     */
    private function status(ModuleEntry $entry, ModuleState $state, array $packages, array $running, bool $queued): ModuleStatus
    {
        [$name, $description] = $this->texts->of($entry, ($packages[$entry->package] ?? null)?->path);
        $requires = $entry->requires;

        if ($queued) {
            $condition = ModuleCondition::TakingOver;
        } elseif ($entry->missing || !$entry->livesIn($packages[$entry->package] ?? null)) {
            $condition = ModuleCondition::Missing;
        } elseif ($entry->faulty !== null) {
            $condition = ModuleCondition::Faulty;
        } elseif ($entry->enabled) {
            $condition = isset($running[$entry->id]) ? ModuleCondition::On : ModuleCondition::Paused;
        } else {
            $condition = ModuleCondition::Off;
        }

        $blockedBy = [];
        foreach ($requires as $required) {
            $other = $state->modules[$required] ?? null;
            if ($other === null || !isset($running[$required])) {
                $blockedBy[] = $this->nameOf($state, $required);
            }
        }

        return new ModuleStatus(
            $entry->id,
            $entry->package,
            $name,
            $description,
            $entry->installedVersion,
            $condition,
            $entry->faulty,
            $requires !== [],
            array_map(fn(string $required): string => $this->nameOf($state, $required), $requires),
            $condition === ModuleCondition::On ? [] : $blockedBy,
            $condition === ModuleCondition::On || $condition === ModuleCondition::Paused || $condition === ModuleCondition::TakingOver ? $this->neededBy($state, $entry->id) : [],
            ($packages[$entry->package] ?? null)?->sources() ?? [],
        );
    }
}
