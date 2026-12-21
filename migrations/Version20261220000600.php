<?php

namespace Vereinshafen\Core\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261220000600 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'The roles a role may grant.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'core__role', function ($table): void {
            $this->ensureColumn($table, 'grants_all', Types::BOOLEAN, ['default' => false, 'notnull' => true]);
        });

        $this->ensureTable($schema, 'core__role_grantable', function ($table): void {
            $this->ensureColumn($table, 'role_id', Types::INTEGER);
            $this->ensureColumn($table, 'grantable_role_id', Types::INTEGER);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['role_id', 'grantable_role_id']);
            }
            $this->ensureIndex($table, ['grantable_role_id'], 'idx_core__role_grantable_target');
            $this->ensureForeignKey($table, 'core__role', ['role_id'], ['id'], 'fk_core__role_grantable_role', ['onDelete' => 'CASCADE']);
            $this->ensureForeignKey($table, 'core__role', ['grantable_role_id'], ['id'], 'fk_core__role_grantable_target', ['onDelete' => 'CASCADE']);
        });
    }

    public function down(Schema $schema): void
    {
        $this->dropTableIfExists($schema, 'core__role_grantable');
        if ($schema->hasTable('core__role') && $schema->getTable('core__role')->hasColumn('grants_all')) {
            $schema->getTable('core__role')->dropColumn('grants_all');
        }
    }
}
