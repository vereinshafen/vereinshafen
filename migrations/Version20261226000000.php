<?php

namespace Vereinshafen\Core\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261226000000 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'Second factor: factors, recovery codes and the switch of a role.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'core__second_factor', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'principal', Types::STRING, ['length' => 100]);
            $this->ensureColumn($table, 'kind', Types::STRING, ['length' => 20]);
            $this->ensureColumn($table, 'label', Types::STRING, ['length' => 100]);
            $this->ensureColumn($table, 'data', Types::TEXT);
            $this->ensureColumn($table, 'created_at', Types::DATETIME_IMMUTABLE);
            $this->ensureColumn($table, 'last_used_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
            $this->ensureIndex($table, ['principal'], 'idx_core__second_factor_principal');
        });

        $this->ensureTable($schema, 'core__recovery_code', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'principal', Types::STRING, ['length' => 100]);
            $this->ensureColumn($table, 'code_hash', Types::STRING, ['length' => 64]);
            $this->ensureColumn($table, 'used_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
            $this->ensureIndex($table, ['principal', 'code_hash'], 'idx_core__recovery_code_principal');
        });

        $this->ensureTable($schema, 'core__role', function ($table): void {
            $this->ensureColumn($table, 'second_factor_required', Types::BOOLEAN, ['default' => false, 'notnull' => true]);
        });
    }

    public function down(Schema $schema): void
    {
        $this->dropTableIfExists($schema, 'core__recovery_code');
        $this->dropTableIfExists($schema, 'core__second_factor');
        if ($schema->hasTable('core__role')) {
            $this->dropColumnIfExists($schema->getTable('core__role'), 'second_factor_required');
        }
    }
}
