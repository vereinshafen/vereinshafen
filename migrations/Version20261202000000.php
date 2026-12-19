<?php

namespace Vereinshafen\Core\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261202000000 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'Areas, roles, the rights of roles and the grants of roles.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'core__area', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'name', Types::STRING, ['length' => 100]);
            $this->ensureColumn($table, 'archived_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
            $this->ensureIndex($table, ['name'], 'uniq_core__area_name', true);
        });

        $this->ensureTable($schema, 'core__role', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'name', Types::STRING, ['length' => 100]);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
            $this->ensureIndex($table, ['name'], 'uniq_core__role_name', true);
        });

        $this->ensureTable($schema, 'core__role_right', function ($table): void {
            $this->ensureColumn($table, 'role_id', Types::INTEGER);
            $this->ensureColumn($table, 'right_key', Types::STRING, ['length' => 190]);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['role_id', 'right_key']);
            }
            $this->ensureForeignKey($table, 'core__role', ['role_id'], ['id'], 'fk_core__role_right_role', ['onDelete' => 'CASCADE']);
        });

        $this->ensureTable($schema, 'core__role_grant', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'role_id', Types::INTEGER);
            $this->ensureColumn($table, 'principal_key', Types::STRING, ['length' => 190]);
            $this->ensureColumn($table, 'area_id', Types::INTEGER, ['notnull' => false]);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
            $this->ensureIndex($table, ['principal_key'], 'idx_core__role_grant_principal');
            $this->ensureIndex($table, ['role_id'], 'idx_core__role_grant_role');
            $this->ensureIndex($table, ['area_id'], 'idx_core__role_grant_area');
            $this->ensureForeignKey($table, 'core__role', ['role_id'], ['id'], 'fk_core__role_grant_role', ['onDelete' => 'CASCADE']);
            $this->ensureForeignKey($table, 'core__area', ['area_id'], ['id'], 'fk_core__role_grant_area');
        });
    }

    public function down(Schema $schema): void
    {
        $this->dropTableIfExists($schema, 'core__role_grant');
        $this->dropTableIfExists($schema, 'core__role_right');
        $this->dropTableIfExists($schema, 'core__role');
        $this->dropTableIfExists($schema, 'core__area');
    }
}
