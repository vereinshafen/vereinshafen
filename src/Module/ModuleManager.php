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
        $running = ModuleSet::of($this->withMissing($state, $packages))->loaded();

        $statuses = [];
        foreach ($state->modules as $entry) {
            $statuses[] = $this->status($entry, $state, $packages, $running);
        }
        foreach ($state->rejected as $package => $why) {
            $statuses[] = new ModuleStatus(null, $package, $package, '', '', ModuleCondition::Faulty, $why, false, [], [], []);
        }
        usort($statuses, static fn(ModuleStatus $a, ModuleStatus $b): int => strcasecmp($a->name, $b->name));

        return $statuses;
    }

    /**
     * The check and the migration run before the new state is written; a failure of either marks the module faulty.
     *
     * @throws ModuleNotFoundException|ModuleDependencyException
     */
    public function enable(string $id): ModuleStatus
    {
        $this->change(function (ModuleState $state) use ($id): ModuleState {
            $entry = $this->entry($state, $id);
            $blocked = [];
            foreach ($this->manifest($entry)?->requires() ?? [] as $required) {
                $other = $state->modules[$required] ?? null;
                if ($other === null || !$other->enabled || $other->faulty !== null || $other->missing) {
                    $blocked[] = $this->nameOf($state, $required);
                }
            }
            if ($blocked !== []) {
                throw new ModuleDependencyException(sprintf('"%s" needs %s switched on first.', $this->nameOf($state, $id), implode(', ', $blocked)));
            }

            $candidate = $state->with($entry->switched(true));
            try {
                $this->process->check($candidate);
                $this->process->migrate($candidate, $id);
            } catch (ModuleCheckFailedException $e) {
                return $state->with($entry->asFaulty($e->getMessage()));
            }

            return $candidate;
        });

        return $this->statusOf($id);
    }

    /** @throws ModuleNotFoundException|ModuleDependencyException */
    public function disable(string $id): ModuleStatus
    {
        $this->change(function (ModuleState $state) use ($id): ModuleState {
            $entry = $this->entry($state, $id);
            $needing = $this->neededBy($state, $id);
            if ($needing !== []) {
                throw new ModuleDependencyException(sprintf('"%s" is needed by %s; switch them off first.', $this->nameOf($state, $id), implode(', ', $needing)));
            }

            return $state->with($entry->switched(false));
        });

        return $this->statusOf($id);
    }

    /** @param callable(ModuleState): ModuleState $change */
    private function change(callable $change): void
    {
        $this->stateFile->exclusive(function () use ($change): void {
            $old = $this->stateFile->read();
            $new = $change($old);
            if ($new !== $old) {
                $this->stateFile->write($new);
                $this->cache->retire($this->kernel->cacheDirFor($old));
            }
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

    private function manifest(ModuleEntry $entry): ?ModuleInterface
    {
        if (!class_exists($entry->manifest)) {
            return null;
        }
        $manifest = new ($entry->manifest)();

        return $manifest instanceof ModuleInterface ? $manifest : null;
    }

    private function nameOf(ModuleState $state, string $id): string
    {
        $entry = $state->modules[$id] ?? null;
        if ($entry === null) {
            return $id;
        }
        $path = ($this->source->packages()[$entry->package] ?? null)?->path;

        return $this->texts->of($id, $path, $this->manifest($entry))[0];
    }

    /** @return list<string> names of the switched-on modules that require $id */
    private function neededBy(ModuleState $state, string $id): array
    {
        $names = [];
        foreach ($state->modules as $other) {
            if ($other->enabled && $other->id !== $id && in_array($id, $this->manifest($other)?->requires() ?? [], true)) {
                $names[] = $this->nameOf($state, $other->id);
            }
        }

        return $names;
    }

    /**
     * @param array<string, InstalledModule> $packages
     */
    private function withMissing(ModuleState $state, array $packages): ModuleState
    {
        foreach ($state->modules as $entry) {
            if (!isset($packages[$entry->package]) && !$entry->missing) {
                $state = $state->with($entry->asMissing(true));
            }
        }

        return $state;
    }

    /**
     * @param array<string, InstalledModule> $packages
     * @param array<string, ModuleInterface> $running
     */
    private function status(ModuleEntry $entry, ModuleState $state, array $packages, array $running): ModuleStatus
    {
        $manifest = $this->manifest($entry);
        [$name, $description] = $this->texts->of($entry->id, ($packages[$entry->package] ?? null)?->path, $manifest);
        $requires = $manifest?->requires() ?? [];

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
        );
    }
}
