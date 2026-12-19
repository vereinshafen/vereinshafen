<?php

namespace Vereinshafen\Core\Module;

use RuntimeException;

/** modules.json in the data directory. */
final class ModuleStateFile
{
    public function __construct(private readonly string $path)
    {
    }

    /** A missing file is an empty state. */
    public function read(): ModuleState
    {
        $json = @file_get_contents($this->path);

        return $json === false || trim($json) === '' ? new ModuleState() : ModuleState::fromJson($json);
    }

    /** Writes a temporary file, then renames it. */
    public function write(ModuleState $state): void
    {
        $directory = dirname($this->path);
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException(sprintf('Cannot create "%s".', $directory));
        }
        $temporary = $this->path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($temporary, $state->toJson() . "\n") === false || !rename($temporary, $this->path)) {
            @unlink($temporary);

            throw new RuntimeException(sprintf('Cannot write "%s".', $this->path));
        }
    }

    /**
     * Runs $change under the lock <path>.lock.
     *
     * @template T
     *
     * @param callable(): T $change
     *
     * @return T
     */
    public function exclusive(callable $change): mixed
    {
        $directory = dirname($this->path);
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException(sprintf('Cannot create "%s".', $directory));
        }
        $lock = fopen($this->path . '.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new RuntimeException(sprintf('Cannot lock "%s".', $this->path));
        }
        try {
            return $change();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
