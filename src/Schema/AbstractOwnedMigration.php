<?php

namespace Vereinshafen\Core\Schema;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\Migrations\AbstractMigration;
use LogicException;

/**
 * Base of every migration of the core and of the modules.
 *
 * Changes tables only through Doctrine's schema object and asks before every
 * change whether it is already there, so an interrupted run can be repeated.
 * The helpers are the one place to adapt for DBAL 5.
 */
abstract class AbstractOwnedMigration extends AbstractMigration
{
    public function isTransactional(): bool
    {
        return false;
    }

    /**
     * The runner compares the schema before and after a migration; raw SQL
     * is invisible to that check. Data is moved in postUp() through the connection.
     */
    protected function addSql(string $sql, array $params = [], array $types = []): void
    {
        throw new LogicException('addSql() is not allowed in a migration; change the schema object and move data in postUp().');
    }

    /** @param callable(Table): void $define */
    protected function ensureTable(Schema $schema, string $name, callable $define): void
    {
        $table = $schema->hasTable($name) ? $schema->getTable($name) : $schema->createTable($name);
        $define($table);
    }

    /** @param array<string, mixed> $options */
    protected function ensureColumn(Table $table, string $name, string $type, array $options = []): void
    {
        if (!$table->hasColumn($name)) {
            $table->addColumn($name, $type, $options);
        }
    }

    /** @param non-empty-list<string> $columns */
    protected function ensureIndex(Table $table, array $columns, string $name, bool $unique = false): void
    {
        if ($table->hasIndex($name)) {
            return;
        }
        if ($unique) {
            $table->addUniqueIndex($columns, $name);
        } else {
            $table->addIndex($columns, $name);
        }
    }

    /**
     * @param non-empty-list<string> $localColumns
     * @param non-empty-list<string> $foreignColumns
     * @param array<string, mixed>   $options
     */
    protected function ensureForeignKey(Table $table, string $foreignTable, array $localColumns, array $foreignColumns, string $name, array $options = []): void
    {
        // Compared by foreign table and columns: the database may have named it differently.
        foreach ($table->getForeignKeys() as $key) {
            if ($key->getForeignTableName() === $foreignTable
                && $key->getLocalColumns() === $localColumns
                && $key->getForeignColumns() === $foreignColumns) {
                return;
            }
        }
        $table->addForeignKeyConstraint($foreignTable, $localColumns, $foreignColumns, $options, $name);
    }

    protected function dropTableIfExists(Schema $schema, string $name): void
    {
        if ($schema->hasTable($name)) {
            $schema->dropTable($name);
        }
    }

    protected function dropColumnIfExists(Table $table, string $name): void
    {
        if ($table->hasColumn($name)) {
            $table->dropColumn($name);
        }
    }
}
