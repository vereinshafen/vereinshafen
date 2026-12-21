<?php

namespace Vereinshafen\Core\Module;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Vereinshafen\Core\Kernel;

/** Lists modules and switches them on and off. */
final class ModuleManager
{
    public function __construct(
        private readonly ModuleStateFile $stateFile,
        private readonly ModuleSourceInterface $source,
        private readonly ModuleProcess $process,
        private readonly ModuleIntake $intake,
        private readonly ModuleCache $cache,
        private readonly ModuleTexts $texts,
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
        $waiting = $this->intake->waiting($state);

        $statuses = [];
        foreach ($state->modules as $entry) {
            if ($this->isCore($entry, $packages)) {
                continue;
            }
            $statuses[] = $this->status($entry, $state, $packages, $running, in_array($entry->id, $waiting, true));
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
        $this->refuseCore($id);
        $this->change(function (ModuleState $state) use ($id): ModuleState {
            $before = $state;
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
            $assets = $this->kernel->getEnvironment() === 'prod' && is_dir($installed->path . '/assets');
            try {
                try {
                    $this->process->check($candidate);
                } catch (ModuleCheckFailedException $e) {
                    $this->refuseIfWaitingCause($before, $candidate, $id, false);

                    throw $e;
                }
                try {
                    $this->process->migrate($candidate, $id);
                } catch (ModuleCheckFailedException $e) {
                    $this->cache->discard($this->kernel->cacheDirFor($candidate));

                    throw $e;
                }
                if ($assets) {
                    try {
                        $this->process->compileAssets($candidate);
                    } catch (ModuleCheckFailedException $e) {
                        $this->cache->discard($this->kernel->cacheDirFor($candidate));
                        $this->refuseIfWaitingCause($before, $candidate, $id, true);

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
        $this->refuseCore($id);
        $this->change(function (ModuleState $state) use ($id): ModuleState {
            $entry = $this->entry($state, $id);
            $needing = $this->neededBy($state, $id);
            if ($needing !== []) {
                throw new ModuleDependencyException(sprintf('"%s" is needed by %s; switch them off first.', $this->nameOf($state, $id), implode(', ', $needing)), $needing);
            }

            $candidate = $state->with($entry->switched(false));
            if (!is_dir($this->kernel->cacheDirFor($candidate))) {
                try {
                    $this->process->check($candidate);
                } catch (ModuleCheckFailedException) {
                }
            }

            return $candidate;
        });

        return $this->statusOf($id);
    }

    /**
     * A step of switching on failed while other modules wait with a changed folder. Those the module does not
     * require (transitively) are the cause when the step passes without them. Otherwise, when it requires waiting
     * ones, the step is tried without the module, its dependents and the others: if that fails, a required waiting
     * module is the cause. In every other case the module is at fault itself and this returns.
     *
     * @throws ModuleDependencyException
     */
    private function refuseIfWaitingCause(ModuleState $before, ModuleState $candidate, string $id, bool $assets): void
    {
        $waiting = array_values(array_filter(
            $this->intake->waiting($before),
            static fn(string $other): bool => $other !== $id && !$before->modules[$other]->missing
        ));
        if ($waiting === []) {
            return;
        }

        $required = $this->requiredBy($candidate, $id);
        $needed = array_values(array_intersect($waiting, $required));
        $rest = array_values(array_diff($waiting, $required));

        if ($rest !== [] && $this->passes($this->without($candidate, $rest), $assets)) {
            $this->refuse($before, $id, $rest);
        }
        if ($needed === []) {
            return;
        }

        // The set without the module: a waiting module in it needs a cache directory of its own, never the live one.
        $trial = $this->without($candidate, [$id, ...$this->dependentsOf($candidate, $id), ...$rest]);
        foreach ($needed as $other) {
            $trial = $trial->with($trial->modules[$other]->withReference('trial-' . bin2hex(random_bytes(4))));
        }
        if (!$this->passes($trial, $assets)) {
            $this->refuse($before, $id, $needed);
        }
    }

    /** @param list<string> $names ids */
    private function refuse(ModuleState $before, string $id, array $names): never
    {
        $names = array_map(fn(string $other): string => $this->nameOf($before, $other), $names);

        throw new ModuleDependencyException(sprintf('"%s" was not switched on: take over or repair first: %s.', $this->nameOf($before, $id), implode(', ', $names)), $names, true);
    }

    /** Repeats the failed step on a trial set, which never goes live. */
    private function passes(ModuleState $trial, bool $assets): bool
    {
        $directory = $this->kernel->cacheDirFor($trial);
        try {
            if ($assets) {
                $this->process->compileAssets($trial, true);
            } else {
                $this->process->check($trial);
            }

            return true;
        } catch (ModuleCheckFailedException) {
            return false;
        } finally {
            $this->cache->discard($directory);
        }
    }

    /** @param list<string> $ids */
    private function without(ModuleState $state, array $ids): ModuleState
    {
        foreach ($ids as $other) {
            $state = $state->with($state->modules[$other]->switched(false));
        }

        return $state;
    }

    /** @return list<string> ids the module requires, directly or through others */
    private function requiredBy(ModuleState $state, string $id): array
    {
        $found = [];
        $todo = [$id];
        while ($todo !== []) {
            foreach ($state->modules[array_pop($todo)]->requires ?? [] as $required) {
                if (!in_array($required, $found, true) && isset($state->modules[$required])) {
                    $found[] = $required;
                    $todo[] = $required;
                }
            }
        }

        return $found;
    }

    /** @return list<string> ids of the modules that require the module, directly or through others */
    private function dependentsOf(ModuleState $state, string $id): array
    {
        $found = [];
        foreach (array_keys($state->modules) as $other) {
            if (in_array($id, $this->requiredBy($state, $other), true)) {
                $found[] = $other;
            }
        }

        return $found;
    }

    /**
     * A step failed: the module is faulty, no longer missing. The set without it may go live now (it did run
     * with the module), so its cache directory is warmed first when it does not exist; if that fails as well, the
     * state is written all the same and the message says so.
     */
    private function failed(ModuleState $state, ModuleEntry $entry, string $message): ModuleState
    {
        $result = $state->with($entry->asFaulty($message)->asMissing(false));
        if (!is_dir($this->kernel->cacheDirFor($result))) {
            try {
                $this->process->check($result);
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
        $running = array_filter(
            $state->modules,
            static fn(ModuleEntry $entry): bool => $entry->enabled && $entry->faulty === null && !$entry->missing && $entry->livesIn($packages[$entry->package] ?? null)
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
    private function status(ModuleEntry $entry, ModuleState $state, array $packages, array $running, bool $waiting): ModuleStatus
    {
        [$name, $description] = $this->texts->of($entry, ($packages[$entry->package] ?? null)?->path);
        $requires = $entry->requires;

        if ($entry->missing || !$entry->livesIn($packages[$entry->package] ?? null)) {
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
            $condition === ModuleCondition::On || $condition === ModuleCondition::Paused || $waiting ? $this->neededBy($state, $entry->id) : [],
            $waiting,
        );
    }
}
