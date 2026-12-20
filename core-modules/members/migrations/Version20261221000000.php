<?php

namespace Vereinshafen\Members\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261221000000 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'Statuses and ranks of members.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'members__status', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'name', Types::STRING, ['length' => 100]);
            $this->ensureColumn($table, 'position', Types::INTEGER);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
            $this->ensureIndex($table, ['name'], 'uniq_members__status_name', true);
        });

        $this->ensureTable($schema, 'members__rank', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'name', Types::STRING, ['length' => 100]);
            $this->ensureColumn($table, 'fee_kind', Types::STRING, ['length' => 20]);
            $this->ensureColumn($table, 'fee_interval', Types::STRING, ['length' => 20]);
            $this->ensureColumn($table, 'fee_cents', Types::BIGINT);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
            $this->ensureIndex($table, ['name'], 'uniq_members__rank_name', true);
        });
    }

    public function down(Schema $schema): void
    {
        $this->dropTableIfExists($schema, 'members__rank');
        $this->dropTableIfExists($schema, 'members__status');
    }
}
