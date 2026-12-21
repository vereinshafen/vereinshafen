<?php

namespace Vereinshafen\Core\Module;

use JsonException;
use RuntimeException;

/** The content of modules.json; immutable. Unknown keys are ignored, missing ones get defaults. */
final readonly class ModuleState
{
    /**
     * @param array<string, ModuleEntry> $modules  by id
     * @param array<string, string>      $rejected package name or folder => why it is not used
     * @param array<string, string>      $seen     package name => fingerprint of its folder when it was last read
     */
    public function __construct(public array $modules = [], public array $rejected = [], public array $seen = [])
    {
    }

    public static function fromJson(string $json): self
    {
        try {
            $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException('modules.json is not valid JSON: ' . $e->getMessage(), 0, $e);
        }
        if (!is_array($data)) {
            throw new RuntimeException('modules.json does not hold an object.');
        }

        $modules = [];
        foreach (self::section($data, 'modules') as $id => $row) {
            if (!is_array($row)) {
                continue;
            }
            $modules[(string) $id] = new ModuleEntry(
                (string) $id,
                self::string($row, 'package'),
                self::string($row, 'manifest'),
                self::string($row, 'bundle'),
                self::string($row, 'installedVersion'),
                self::string($row, 'reference'),
                ($row['enabled'] ?? false) === true,
                isset($row['faulty']) && is_string($row['faulty']) ? $row['faulty'] : null,
                ($row['missing'] ?? false) === true,
                self::strings($row, 'requires'),
                self::strings($row, 'optional'),
                self::string($row, 'name'),
                self::string($row, 'description'),
                self::string($row, 'folder'),
                self::string($row, 'notified')
            );
        }

        $rejected = [];
        foreach (self::section($data, 'rejected') as $name => $why) {
            if (is_string($why)) {
                $rejected[(string) $name] = $why;
            }
        }

        $seen = [];
        foreach (self::section($data, 'seen') as $name => $fingerprint) {
            if (is_string($fingerprint)) {
                $seen[(string) $name] = $fingerprint;
            }
        }

        return new self($modules, $rejected, $seen);
    }

    public function toJson(): string
    {
        $modules = [];
        foreach ($this->modules as $id => $entry) {
            $modules[$id] = [
                'package' => $entry->package,
                'manifest' => $entry->manifest,
                'bundle' => $entry->bundle,
                'installedVersion' => $entry->installedVersion,
                'reference' => $entry->reference,
                'enabled' => $entry->enabled,
                'faulty' => $entry->faulty,
                'missing' => $entry->missing,
                'requires' => $entry->requires,
                'optional' => $entry->optional,
                'name' => $entry->name,
                'description' => $entry->description,
                'folder' => $entry->folder,
                'notified' => $entry->notified,
            ];
        }

        return json_encode(
            ['modules' => (object) $modules, 'rejected' => (object) $this->rejected, 'seen' => (object) $this->seen],
            JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
    }

    public function with(ModuleEntry $entry): self
    {
        return new self([...$this->modules, $entry->id => $entry], $this->rejected, $this->seen);
    }

    /** @param array<string, string> $rejected */
    public function withRejected(array $rejected): self
    {
        return new self($this->modules, $rejected, $this->seen);
    }

    /** @param array<string, string> $seen */
    public function withSeen(array $seen): self
    {
        return new self($this->modules, $this->rejected, $seen);
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<mixed>
     */
    private static function section(array $data, string $key): array
    {
        return is_array($data[$key] ?? null) ? $data[$key] : [];
    }

    /** @param array<mixed> $row */
    private static function string(array $row, string $key): string
    {
        return is_string($row[$key] ?? null) ? $row[$key] : '';
    }

    /**
     * @param array<mixed> $row
     *
     * @return list<string>
     */
    private static function strings(array $row, string $key): array
    {
        return is_array($row[$key] ?? null) ? array_values(array_filter($row[$key], is_string(...))) : [];
    }
}
