<?php

namespace Vereinshafen\Core\Module;

use JsonException;
use RuntimeException;

/** The content of modules.json; immutable. Unknown keys are ignored, missing ones get defaults. */
final readonly class ModuleState
{
    /**
     * @param array<string, ModuleEntry>  $modules  by id
     * @param array<string, PackageEntry> $packages by package name
     * @param array<string, string>       $rejected package name => why it cannot be registered
     */
    public function __construct(public array $modules = [], public array $packages = [], public array $rejected = [])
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
                self::string($row, 'description')
            );
        }

        $packages = [];
        foreach (self::section($data, 'packages') as $name => $row) {
            if (!is_array($row)) {
                continue;
            }
            $repository = $row['repository'] ?? null;
            $packages[(string) $name] = new PackageEntry(
                (string) $name,
                self::string($row, 'constraint'),
                is_array($repository) ? ['type' => self::string($repository, 'type'), 'url' => self::string($repository, 'url')] : null,
                isset($row['error']) && is_string($row['error']) ? $row['error'] : null
            );
        }

        $rejected = [];
        foreach (self::section($data, 'rejected') as $name => $why) {
            if (is_string($why)) {
                $rejected[(string) $name] = $why;
            }
        }

        return new self($modules, $packages, $rejected);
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
            ];
        }
        $packages = [];
        foreach ($this->packages as $name => $entry) {
            $packages[$name] = ['constraint' => $entry->constraint, 'repository' => $entry->repository, 'error' => $entry->error];
        }

        return json_encode(
            ['modules' => (object) $modules, 'packages' => (object) $packages, 'rejected' => (object) $this->rejected],
            JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
    }

    public function with(ModuleEntry $entry): self
    {
        return new self([...$this->modules, $entry->id => $entry], $this->packages, $this->rejected);
    }

    public function withPackage(PackageEntry $entry): self
    {
        return new self($this->modules, [...$this->packages, $entry->package => $entry], $this->rejected);
    }

    /** @param array<string, string> $rejected */
    public function withRejected(array $rejected): self
    {
        return new self($this->modules, $this->packages, $rejected);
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
