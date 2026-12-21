<?php

namespace Vereinshafen\Core\Module;

/** What the update decides about the modules, with no process and no kernel: the command and the web run share it. */
final class ModuleDecisions
{
    /**
     * @param array<string, list<string>> $needs the ids a module needs or uses, by id
     *
     * @return list<string> the ids, those a module needs before the module
     */
    public static function order(array $needs): array
    {
        $ordered = [];
        $visit = static function (string $id) use (&$visit, &$ordered, $needs): void {
            if (!isset($needs[$id]) || in_array($id, $ordered, true)) {
                return;
            }
            $ordered[] = $id; // a cycle ends here; the start check reports it
            foreach ($needs[$id] as $other) {
                $visit($other);
            }
            $ordered = [...array_diff($ordered, [$id]), $id];
        };
        foreach (array_keys($needs) as $id) {
            $visit($id);
        }

        return $ordered;
    }

    /**
     * @param array<string, InstalledModule> $packages
     *
     * @return list<string> ids of the core modules that are on, those a module needs before the module
     */
    public static function coreIds(ModuleState $state, array $packages): array
    {
        $ids = [];
        foreach ($packages as $package) {
            if ($package->delivered) {
                foreach ($state->modules as $id => $entry) {
                    if ($entry->package === $package->package) {
                        $ids[] = $id;
                    }
                }
            }
        }

        return array_values(array_intersect(self::running($state), $ids));
    }

    /** @return list<string> ids of the modules that are on, those a module needs before the module */
    public static function running(ModuleState $state): array
    {
        $ordered = [];
        $seen = [];
        $visit = static function (string $id) use (&$visit, &$ordered, &$seen, $state): void {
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

    /** @param list<string> $keep */
    public static function withOnly(ModuleState $state, array $keep): ModuleState
    {
        return new ModuleState(array_map(static fn(ModuleEntry $entry): ModuleEntry => $entry->switched(in_array($entry->id, $keep, true)), $state->modules));
    }

    /**
     * The core module and the core modules it needs.
     *
     * @param list<string> $core
     *
     * @return list<string>
     */
    public static function coreWith(ModuleState $state, array $core, string $id): array
    {
        $ids = [];
        $queue = [$id];
        while ($queue !== []) {
            $next = array_pop($queue);
            if (in_array($next, $ids, true) || !in_array($next, $core, true)) {
                continue;
            }
            $ids[] = $next;
            array_push($queue, ...$state->modules[$next]->requires);
        }

        return $ids;
    }

    /**
     * The set a module is tried in: the core modules and the modules of $order before it that run, without those that failed.
     *
     * @param list<string> $core
     * @param list<string> $order the non-core ids in the order of their trials
     */
    public static function trialSet(ModuleState $state, array $core, array $order, string $id): ModuleState
    {
        $running = self::running($state);
        $keep = $core;
        foreach ($order as $other) {
            if ($other === $id) {
                $keep[] = $id;
                break;
            }
            if (in_array($other, $running, true)) {
                $keep[] = $other;
            }
        }

        return self::withOnly($state, $keep);
    }
}
