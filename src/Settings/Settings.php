<?php

namespace Vereinshafen\Core\Settings;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;

/** Key/value settings of the installation; values are stored as JSON. */
final class Settings
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function get(string $name, mixed $default = null): mixed
    {
        $value = $this->connection->fetchOne('SELECT value FROM core_setting WHERE name = ?', [$name]);

        return false === $value ? $default : json_decode((string) $value, true, 512, \JSON_THROW_ON_ERROR);
    }

    /** A secret value is never shown in the interface once stored. */
    public function set(string $name, mixed $value, bool $secret = false): void
    {
        $json = json_encode($value, \JSON_THROW_ON_ERROR);
        $changed = $this->connection->update('core_setting', ['value' => $json, 'secret' => $secret], ['name' => $name], ['secret' => Types::BOOLEAN]);
        if (0 === $changed && false === $this->connection->fetchOne('SELECT 1 FROM core_setting WHERE name = ?', [$name])) {
            $this->connection->insert('core_setting', ['name' => $name, 'value' => $json, 'secret' => $secret], ['secret' => Types::BOOLEAN]);
        }
    }
}
