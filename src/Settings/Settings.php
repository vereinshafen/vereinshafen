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
        $value = $this->connection->fetchOne('SELECT value FROM core__setting WHERE name = ?', [$name]);

        return $value === false ? $default : json_decode((string) $value, true, 512, JSON_THROW_ON_ERROR);
    }

    /** A secret value is never shown in the interface once stored. */
    public function set(string $name, mixed $value, bool $secret = false): void
    {
        $json = json_encode($value, JSON_THROW_ON_ERROR);
        $changed = $this->connection->update('core__setting', ['value' => $json, 'secret' => $secret], ['name' => $name], ['secret' => Types::BOOLEAN]);
        if ($changed === 0 && $this->connection->fetchOne('SELECT 1 FROM core__setting WHERE name = ?', [$name]) === false) {
            $this->connection->insert('core__setting', ['name' => $name, 'value' => $json, 'secret' => $secret], ['secret' => Types::BOOLEAN]);
        }
    }
}
