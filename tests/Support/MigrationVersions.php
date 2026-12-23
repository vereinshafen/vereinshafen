<?php

namespace Vereinshafen\Core\Tests\Support;

use Doctrine\DBAL\Connection;

/** The record of the migrations that ran, for tests of an update. */
final class MigrationVersions
{
    /**
     * Removes the record of the migrations of an owner after the given one, so the next run does them (again).
     *
     * @param string $owner      "core" or the id of a module
     * @param string $lastBefore the class name of the newest migration before the update, e.g. "Version20261221000000"
     */
    public static function forgetAfter(Connection $connection, string $owner, string $lastBefore): void
    {
        $table = $owner . '__migration_versions';
        foreach ($connection->fetchFirstColumn('SELECT version FROM ' . $table) as $version) {
            $class = substr((string) $version, (int) strrpos((string) $version, '\\') + 1);
            if (strcmp($class, $lastBefore) > 0) {
                $connection->delete($table, ['version' => $version]);
            }
        }
    }
}
