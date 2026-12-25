<?php

namespace Vereinshafen\Core\Module;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Vereinshafen\Core\Kernel;

/**
 * The module part of the update: takes in the module folders, marks missing ones, migrates every module,
 * and checks the set that is switched on. A module that fails is marked faulty and the update goes on;
 * a core module that fails stops the update.
 */
final class ModuleUpdater
{
    public function __construct(
        private readonly ModuleIntake $intake,
        private readonly ModuleStateFile $stateFile,
        private readonly ModuleProcess $process,
        private readonly ModuleCache $cache,
        private readonly TakeOverMail $mail,
        #[Autowire(service: 'kernel')]
        private readonly Kernel $kernel,
    ) {
    }

    /** @return list<string> lines for the console; a broken core module throws CoreModuleBrokenException and nothing is written */
    // @phpstan-ignore vereinshafen.unaskedWrite (the update command of the server, the system acts (SEC-20))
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
        (new Filesystem())->mkdir($this->kernel->dataDir() . '/modules');
        $state = $this->intake->takeAll($before, $lines);
        $core = $this->coreIds($state);
        $changed = ModuleIntake::changed($before, $state);
        $state = $this->migrate($state, $core, $changed, $lines);
        $state = $this->check($state, $core, $changed, $lines);
        $this->stateFile->write($state);

        $this->cache->retire($this->kernel->cacheDirFor($before));
        $this->cache->prune();

        return $lines;
    }

    /** @return list<string> ids of the core modules, which the kernel switches on, those a module needs before the module */
    private function coreIds(ModuleState $state): array
    {
        return ModuleDecisions::coreIds($state, $this->kernel->moduleSource()->packages($state));
    }

    /**
     * @param list<string> $core
     * @param list<string> $changed switched on, folder changed in this update: a failure holds them
     * @param list<string> $lines
     */
    private function migrate(ModuleState $state, array $core, array $changed, array &$lines): ModuleState
    {
        // The migrations run with no module loaded: they do not depend on one.
        $bare = ModuleDecisions::withOnly($state, []);
        // Core modules first: one that fails stops the update.
        $ids = [...$core, ...array_diff(array_keys($state->modules), $core)];
        $packages = $this->kernel->moduleSource()->packages($state);
        foreach ($ids as $id) {
            $entry = $state->modules[$id];
            if ($entry->missing || ($packages[$entry->package] ?? null)?->misfit() !== null) {
                continue;
            }
            try {
                $this->process->migrate($bare, $id);
            } catch (ModuleCheckFailedException $e) {
                if (in_array($id, $core, true)) {
                    throw new CoreModuleBrokenException(sprintf('The core module "%s" cannot be migrated: %s', $id, $e->getMessage()), 0, $e);
                }
                $state = $this->fail($state, $id, $changed, $e->getMessage());
                $lines[] = sprintf('Module "%s" is faulty: %s', $id, $e->getMessage());
            }
        }

        return $state;
    }

    /**
     * @param list<string> $core
     * @param list<string> $changed
     * @param list<string> $lines
     */
    private function check(ModuleState $state, array $core, array $changed, array &$lines): ModuleState
    {
        try {
            $this->process->check($state);

            return $state;
        } catch (ModuleCheckFailedException) {
            // The set as a whole fails; the steps below find the part that does.
        }
        // The set without any other module: the core modules stay on.
        $others = ModuleDecisions::withOnly($state, $core);
        try {
            $this->process->check($others);
        } catch (ModuleCheckFailedException $e) {
            throw new CoreModuleBrokenException($this->brokenCore($state, $core) ?? 'The core modules cannot run: ' . $e->getMessage(), 0, $e);
        }
        $running = array_values(array_diff(ModuleDecisions::running($state), $core));

        // The whole set fails: add the modules one by one to find the one that does.
        $accepted = ModuleDecisions::withOnly($state, $core);
        foreach ($running as $id) {
            $trial = $accepted->with($state->modules[$id]);
            try {
                $this->process->check($trial);
                $accepted = $trial;
            } catch (ModuleCheckFailedException $e) {
                $state = $this->fail($state, $id, $changed, $e->getMessage());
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

    /** @param list<string> $changed */
    private function fail(ModuleState $state, string $id, array $changed, string $message): ModuleState
    {
        if (in_array($id, $changed, true)) {
            return $this->mail->hold($state, $id, $message);
        }

        return $state->with($state->modules[$id]->asFaulty($message));
    }

    /**
     * Tries the core modules one after another, each with the core modules it needs.
     *
     * @param list<string> $core
     *
     * @return string|null the message that names the first core module that does not run
     */
    private function brokenCore(ModuleState $state, array $core): ?string
    {
        foreach ($core as $id) {
            $ids = ModuleDecisions::coreWith($state, $core, $id);
            $packages = array_map(static fn(string $one): string => $state->modules[$one]->package, $ids);
            try {
                $this->process->trial(ModuleDecisions::withOnly($state, $ids), $packages);
            } catch (ModuleCheckFailedException $e) {
                return sprintf('The core module "%s" cannot run: %s', $id, $e->getMessage());
            }
        }

        return null;
    }
}
