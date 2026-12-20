<?php

namespace Vereinshafen\Members\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261221000100 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'Custom fields, members and their membership periods.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'members__field', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'key', Types::STRING, ['length' => 64]);
            $this->ensureColumn($table, 'label', Types::STRING, ['length' => 100]);
            $this->ensureColumn($table, 'type', Types::STRING, ['length' => 20]);
            $this->ensureColumn($table, 'options', Types::JSON);
            $this->ensureColumn($table, 'position', Types::INTEGER);
            $this->ensureColumn($table, 'in_list', Types::BOOLEAN);
            $this->ensureColumn($table, 'required', Types::BOOLEAN);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
            $this->ensureIndex($table, ['key'], 'uniq_members__field_key', true);
            $this->ensureIndex($table, ['label'], 'uniq_members__field_label', true);
        });

        $this->ensureTable($schema, 'members__member', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'first_name', Types::STRING, ['length' => 100]);
            $this->ensureColumn($table, 'last_name', Types::STRING, ['length' => 100]);
            $this->ensureColumn($table, 'nickname', Types::STRING, ['length' => 100, 'notnull' => false]);
            $this->ensureColumn($table, 'street', Types::STRING, ['length' => 190, 'notnull' => false]);
            $this->ensureColumn($table, 'postal_code', Types::STRING, ['length' => 20, 'notnull' => false]);
            $this->ensureColumn($table, 'city', Types::STRING, ['length' => 100, 'notnull' => false]);
            $this->ensureColumn($table, 'country', Types::STRING, ['length' => 2, 'notnull' => false]);
            $this->ensureColumn($table, 'email', Types::STRING, ['length' => 190, 'notnull' => false]);
            $this->ensureColumn($table, 'status_id', Types::INTEGER, ['notnull' => false]);
            $this->ensureColumn($table, 'rank_id', Types::INTEGER, ['notnull' => false]);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
            $this->ensureIndex($table, ['status_id'], 'idx_members__member_status');
            $this->ensureIndex($table, ['rank_id'], 'idx_members__member_rank');
            $this->ensureForeignKey($table, 'members__status', ['status_id'], ['id'], 'fk_members__member_status');
            $this->ensureForeignKey($table, 'members__rank', ['rank_id'], ['id'], 'fk_members__member_rank');
        });

        $this->ensureTable($schema, 'members__period', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'member_id', Types::INTEGER);
            $this->ensureColumn($table, 'joined_on', Types::DATE_IMMUTABLE);
            $this->ensureColumn($table, 'left_on', Types::DATE_IMMUTABLE, ['notnull' => false]);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
            $this->ensureIndex($table, ['member_id'], 'idx_members__period_member');
            $this->ensureForeignKey($table, 'members__member', ['member_id'], ['id'], 'fk_members__period_member', ['onDelete' => 'CASCADE']);
        });

        $this->ensureTable($schema, 'members__field_value', function ($table): void {
            $this->ensureColumn($table, 'member_id', Types::INTEGER);
            $this->ensureColumn($table, 'field_id', Types::INTEGER);
            $this->ensureColumn($table, 'value', Types::TEXT);
            $this->ensureColumn($table, 'number_value', Types::DECIMAL, ['precision' => 21, 'scale' => 6, 'notnull' => false]);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['member_id', 'field_id']);
            }
            $this->ensureIndex($table, ['field_id'], 'idx_members__field_value_field');
            $this->ensureForeignKey($table, 'members__member', ['member_id'], ['id'], 'fk_members__field_value_member', ['onDelete' => 'CASCADE']);
            $this->ensureForeignKey($table, 'members__field', ['field_id'], ['id'], 'fk_members__field_value_field', ['onDelete' => 'CASCADE']);
        });
    }

    public function down(Schema $schema): void
    {
        $this->dropTableIfExists($schema, 'members__field_value');
        $this->dropTableIfExists($schema, 'members__period');
        $this->dropTableIfExists($schema, 'members__member');
        $this->dropTableIfExists($schema, 'members__field');
    }
}
