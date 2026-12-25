<?php

namespace Vereinshafen\Core\Access;

/**
 * Opens the system for one callback. Registered only under the id 'vereinshafen.system_scope'
 * (private, no alias), so nothing can autowire it by its type. Not a ResetInterface: the reset
 * after each queued message leaves it open.
 */
final class SystemScope
{
    private int $depth = 0;

    /**
     * Nested calls are allowed; the scope closes in finally.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function run(callable $work): mixed
    {
        ++$this->depth;
        try {
            return $work();
        } finally {
            --$this->depth;
        }
    }

    public function isOpen(): bool
    {
        return $this->depth > 0;
    }
}
