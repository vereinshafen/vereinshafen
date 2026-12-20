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
        $packages = $this->source->packages();
        $running = $this->running($state, $packages);
        $waiting = $this->intake->waiting($state);

        $statuses = [];
        foreach ($state->modules as $entry) {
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
     * compiled before the new state is written; a failure of any of them marks the module faulty. A module whose package is not installed is left as it is (condition Missing).
     *
     * @throws ModuleNotFoundException|ModuleDependencyException
     */
    public function enable(string $id): ModuleStatus
    {
        $this->change(function (ModuleState $state) use ($id): ModuleState {
            $entry = $this->entry($state, $id);
            $installed = $this->source->packages()[$entry->package] ?? null;
            if ($installed === null) {
                return $state;
            }

            // The folder as it is now (also a changed or returned one of a module that is on) replaces the description.
            try {
                $state = $this->intake->take($state, $id);
                $entry = $this->entry($state, $id);
            } catch (ModuleCheckFailedException $e) {
                return $state->with($entry->asFaulty($e->getMessage()));
            }

            $running = $this->running($state, $this->source->packages());
            $blocked = [];
            foreach ($entry->requires as $required) {
                if (!isset($running[$required])) {
                    $blocked[] = $this->nameOf($state, $required);
                }
            }
            if ($blocked !== []) {
                throw new ModuleDependencyException(sprintf('"%s" needs %s switched on and running first.', $this->nameOf($state, $id), implode(', ', $blocked)));
            }

            $candidate = $state->with($entry->switched(true));
            try {
                $this->process->check($candidate);
                try {
                    $this->process->migrate($candidate, $id);
                } catch (ModuleCheckFailedException $e) {
                    $this->cache->discard($this->kernel->cacheDirFor($candidate));

                    throw $e;
                }
                if ($this->kernel->getEnvironment() === 'prod' && is_dir($installed->path . '/assets')) {
                    try {
                        $this->process->compileAssets($candidate);
                    } catch (ModuleCheckFailedException $e) {
                        $this->cache->discard($this->kernel->cacheDirFor($candidate));

                        throw $e;
                    }
                }
            } catch (ModuleCheckFailedException $e) {
                return $state->with($entry->asFaulty($e->getMessage()));
            }

            return $candidate;
        });

        return $this->statusOf($id);
    }

    /**
     * The directory of the new set is warmed first when it does not exist; if that fails, the module is switched off all the same.
     *
     * @throws ModuleNotFoundException|ModuleDependencyException
     */
    public function disable(string $id): ModuleStatus
    {
        $this->change(function (ModuleState $state) use ($id): ModuleState {
            $entry = $this->entry($state, $id);
            $needing = $this->neededBy($state, $id);
            if ($needing !== []) {
                throw new ModuleDependencyException(sprintf('"%s" is needed by %s; switch them off first.', $this->nameOf($state, $id), implode(', ', $needing)));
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

        return $this->texts->of($entry, ($this->source->packages()[$entry->package] ?? null)?->path)[0];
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
            static fn(ModuleEntry $entry): bool => $entry->enabled && $entry->faulty === null && !$entry->missing && isset($packages[$entry->package])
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

        if ($entry->missing || !isset($packages[$entry->package])) {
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
            $condition === ModuleCondition::On ? $this->neededBy($state, $entry->id) : [],
            $waiting,
        );
    }
}
