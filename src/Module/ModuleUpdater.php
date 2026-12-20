<?php

namespace Vereinshafen\Core\Module;

use RuntimeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Finder\Finder;
use UnexpectedValueException;
use Vereinshafen\Core\Kernel;

/**
 * The module part of the update: registers installed packages, marks missing ones, migrates every module,
 * and checks the set that is switched on. A module that fails is marked faulty and the update goes on.
 */
final class ModuleUpdater
{
    public function __construct(
        private readonly ModuleSourceInterface $source,
        private readonly ModuleStateFile $stateFile,
        private readonly ModuleProcess $process,
        private readonly ModuleCache $cache,
        #[Autowire(service: 'kernel')]
        private readonly Kernel $kernel,
    ) {
    }

    /** @return list<string> lines for the console */
    public function update(): array
    {
        return $this->stateFile->exclusive(fn(): array => $this->run());
    }

    /** @return list<string> */
    private function run(): array
    {
        $lines = [];
        $before = $this->stateFile->read();
        // Nothing goes live before the set is checked and its cache directory is built (E22).
        $state = $this->register($before, $lines);
        $state = $this->migrate($state, $lines);
        $state = $this->check($state, $lines);
        $this->stateFile->write($state);

        $this->cache->retire($this->kernel->cacheDirFor($before));
        $this->cache->prune();

        return $lines;
    }

    /** @param list<string> $lines */
    private function register(ModuleState $state, array &$lines): ModuleState
    {
        $packages = $this->source->packages();
        $byPackage = [];
        foreach ($state->modules as $entry) {
            $byPackage[$entry->package] = $entry;
        }

        $rejected = [];
        foreach ($packages as $name => $package) {
            $entry = $byPackage[$name] ?? null;
            // Once, before the manifest is read: files that arrive meanwhile are not counted as read.
            try {
                $reference = $package->reference();
            } catch (RuntimeException|UnexpectedValueException $e) {
                $message = sprintf('The files of the folder cannot be read: %s', $e->getMessage());
                if ($entry !== null) {
                    $state = $state->with($entry->asFaulty($message));
                } else {
                    $rejected[$name] = $message;
                }
                $lines[] = sprintf('%s: %s', $name, $message);
                continue;
            }
            if ($entry !== null && $entry->reference === $reference) {
                $state = $state->with($entry->asMissing(false));
                continue;
            }
            try {
                $description = $this->process->describe($package);
            } catch (ModuleCheckFailedException $e) {
                if ($entry !== null) {
                    $state = $state->with($entry->asFaulty($e->getMessage()));
                } else {
                    $rejected[$name] = $e->getMessage();
                }
                $lines[] = sprintf('%s: %s', $name, $e->getMessage());
                continue;
            }
            if ($entry !== null && $entry->id !== $description->id) {
                $message = sprintf('The id of the module changed from "%s" to "%s".', $entry->id, $description->id);
                $state = $state->with($entry->asFaulty($message));
                $lines[] = sprintf('%s: %s', $name, $message);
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
                $this->touchPhpFiles($package->path);
                $lines[] = sprintf('Module "%s" changed to version %s.', $description->id, $description->version);
            }
            $state = $state->with((new ModuleEntry(
                $description->id,
                $name,
                $package->manifest,
                $description->bundle,
                $description->version,
                $reference,
                $entry !== null && $entry->enabled,
                $entry?->faulty,
            ))->described($description));
        }

        foreach ($state->modules as $entry) {
            if (!isset($packages[$entry->package]) && !$entry->missing) {
                $state = $state->with($entry->asMissing(true));
                $lines[] = sprintf('Module "%s" is missing: its package is not installed.', $entry->id);
            }
        }

        return $state->withRejected($rejected);
    }

    /** @param list<string> $lines */
    private function migrate(ModuleState $state, array &$lines): ModuleState
    {
        // The migrations run with no module loaded: they do not depend on one.
        $bare = new ModuleState(array_map(static fn(ModuleEntry $entry): ModuleEntry => $entry->switched(false), $state->modules));
        foreach ($state->modules as $id => $entry) {
            if ($entry->missing) {
                continue;
            }
            try {
                $this->process->migrate($bare, $id);
            } catch (ModuleCheckFailedException $e) {
                $state = $state->with($state->modules[$id]->asFaulty($e->getMessage()));
                $lines[] = sprintf('Module "%s" is faulty: %s', $id, $e->getMessage());
            }
        }

        return $state;
    }

    /** @param list<string> $lines */
    private function check(ModuleState $state, array &$lines): ModuleState
    {
        try {
            $this->process->check($state);

            return $state;
        } catch (ModuleCheckFailedException $e) {
            $whole = $e;
        }
        $running = $this->running($state);
        if ($running === []) {
            $lines[] = 'The application does not start: ' . $whole->getMessage();

            return $state;
        }

        // The whole set fails: add the modules one by one to find the one that does.
        $accepted = new ModuleState(array_map(static fn(ModuleEntry $entry): ModuleEntry => $entry->switched(false), $state->modules));
        foreach ($running as $id) {
            $trial = $accepted->with($state->modules[$id]);
            try {
                $this->process->check($trial);
                $accepted = $trial;
            } catch (ModuleCheckFailedException $e) {
                $state = $state->with($state->modules[$id]->asFaulty($e->getMessage()));
                $lines[] = sprintf('Module "%s" is faulty and switched off: %s', $id, $e->getMessage());
            }
        }
        try {
            $this->process->check($state);
        } catch (ModuleCheckFailedException $e) {
            $lines[] = 'The set of modules that is left does not start: ' . $e->getMessage();
        }

        return $state;
    }

    /** @return list<string> ids of the modules that are on, those a module needs before the module */
    private function running(ModuleState $state): array
    {
        $ordered = [];
        $seen = [];
        $visit = function (string $id) use (&$visit, &$ordered, &$seen, $state): void {
            $entry = $state->modules[$id] ?? null;
            if ($entry === null || !$entry->enabled || $entry->faulty !== null || $entry->missing || isset($seen[$id])) {
                return;
            }
            $seen[$id] = true;
            foreach ([...$entry->requires, ...$entry->optional] as $other) {
                $visit($other);
            }
            $ordered[] = $id;
        };
        foreach (array_keys($state->modules) as $id) {
            $visit($id);
        }

        return $ordered;
    }

    /** The files get the current time, so running requests do not keep the old code. */
    private function touchPhpFiles(string $path): void
    {
        foreach ((new Finder())->files()->in($path)->name('*.php') as $file) {
            @touch($file->getPathname());
        }
    }
}
