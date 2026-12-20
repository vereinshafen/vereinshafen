<?php

namespace Vereinshafen\Core\Settings;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;

/** Key/value settings of the installation; values are stored as JSON. */
final class Settings
{
    public function __construct(private readonly Connection $connection, private readonly SecretBox $secretBox)
    {
    }

    public function get(string $name, mixed $default = null): mixed
    {
        $row = $this->connection->fetchAssociative('SELECT value, secret FROM core__setting WHERE name = ?', [$name]);
        if ($row === false) {
            return $default;
        }
        $json = (string) $row['value'];
        if ($row['secret']) {
            $sealed = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            if (is_string($sealed) && str_starts_with($sealed, 'v1:')) {
                $json = $this->secretBox->open($sealed);
            }
        }

        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    /** A secret value is never shown in the interface once stored. */
    public function set(string $name, mixed $value, bool $secret = false): void
    {
        $json = json_encode($value, JSON_THROW_ON_ERROR);
        if ($secret) {
            $json = json_encode($this->secretBox->seal($json), JSON_THROW_ON_ERROR);
        }
        $changed = $this->connection->update('core__setting', ['value' => $json, 'secret' => $secret], ['name' => $name], ['secret' => Types::BOOLEAN]);
        if ($changed === 0 && $this->connection->fetchOne('SELECT 1 FROM core__setting WHERE name = ?', [$name]) === false) {
            $this->connection->insert('core__setting', ['name' => $name, 'value' => $json, 'secret' => $secret], ['secret' => Types::BOOLEAN]);
        }
    }
}
