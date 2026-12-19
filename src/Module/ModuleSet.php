<?php

namespace Vereinshafen\Core\Module;

/** Which modules run: enabled, not faulty, not missing, class present, every required one running. */
final readonly class ModuleSet
{
    /** @param array<string, ModuleInterface> $loaded */
    private function __construct(private array $loaded)
    {
    }

    public static function of(ModuleState $state): self
    {
        /** @var array<string, ModuleInterface> $candidates */
        $candidates = [];
        foreach ($state->modules as $id => $entry) {
            if (!$entry->enabled || $entry->faulty !== null || $entry->missing) {
                continue;
            }
            if (!class_exists($entry->manifest)) {
                continue;
            }
            $manifest = new ($entry->manifest)();
            if ($manifest instanceof ModuleInterface) {
                $candidates[$id] = $manifest;
            }
        }

        do {
            $removed = false;
            foreach ($candidates as $id => $manifest) {
                if (array_diff($manifest->requires(), array_keys($candidates)) !== []) {
                    unset($candidates[$id]);
                    $removed = true;
                }
            }
        } while ($removed);

        $ordered = [];
        $visiting = [];
        $visit = static function (string $id) use (&$visit, &$ordered, &$visiting, $candidates): void {
            if (isset($ordered[$id]) || isset($visiting[$id])) {
                return;
            }
            $visiting[$id] = true;
            foreach ([...$candidates[$id]->requires(), ...$candidates[$id]->optional()] as $other) {
                if (isset($candidates[$other])) {
                    $visit($other);
                }
            }
            unset($visiting[$id]);
            $ordered[$id] = $candidates[$id];
        };
        foreach (array_keys($candidates) as $id) {
            $visit($id);
        }

        return new self($ordered);
    }

    /** @return array<string, ModuleInterface> by id; required and optional ones before those that name them */
    public function loaded(): array
    {
        return $this->loaded;
    }
}
