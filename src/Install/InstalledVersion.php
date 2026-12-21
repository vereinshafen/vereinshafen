<?php

namespace Vereinshafen\Core\Install;

use RuntimeException;

/** <data dir>/installed.json: {"version": "<Version::CURRENT>"} */
final class InstalledVersion
{
    public function __construct(private readonly string $dataDir)
    {
    }

    public function read(): ?string
    {
        $json = @file_get_contents($this->file());
        $data = $json === false ? null : json_decode($json, true);

        return is_array($data) && is_string($data['version'] ?? null) ? $data['version'] : null;
    }

    /** Written to a temporary name, then renamed. */
    public function write(string $version): void
    {
        if (!is_dir($this->dataDir) && !@mkdir($this->dataDir, 0775, true) && !is_dir($this->dataDir)) {
            throw new RuntimeException(sprintf('The folder "%s" cannot be created.', $this->dataDir));
        }
        $temporary = $this->file() . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($temporary, json_encode(['version' => $version], JSON_THROW_ON_ERROR)) === false || !rename($temporary, $this->file())) {
            @unlink($temporary);

            throw new RuntimeException('installed.json cannot be written.');
        }
    }

    private function file(): string
    {
        return $this->dataDir . '/installed.json';
    }
}
