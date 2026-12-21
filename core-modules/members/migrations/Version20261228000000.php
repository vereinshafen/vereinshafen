<?php

namespace Vereinshafen\Members\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261228000000 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'Fields a member may change, the change log of members and waiting e-mail changes.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'members__field', function ($table): void {
            $this->ensureColumn($table, 'member_editable', Types::BOOLEAN, ['default' => false]);
        });

        $this->ensureTable($schema, 'members__change', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'member_id', Types::INTEGER);
            $this->ensureColumn($table, 'at', Types::DATETIME_IMMUTABLE);
            $this->ensureColumn($table, 'principal_key', Types::STRING, ['length' => 190]);
            $this->ensureColumn($table, 'fields', Types::JSON);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
            $this->ensureIndex($table, ['member_id'], 'idx_members__change_member');
        });

        $this->ensureTable($schema, 'members__email_change', function ($table): void {
            $this->ensureColumn($table, 'member_id', Types::INTEGER);
            $this->ensureColumn($table, 'new_email', Types::STRING, ['length' => 190]);
            $this->ensureColumn($table, 'token_hash', Types::STRING, ['length' => 64]);
            $this->ensureColumn($table, 'expires_at', Types::DATETIME_IMMUTABLE);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['member_id']);
            }
            $this->ensureIndex($table, ['token_hash'], 'uniq_members__email_change_token', true);
        });
    }

    public function down(Schema $schema): void
    {
        $this->dropTableIfExists($schema, 'members__email_change');
        $this->dropTableIfExists($schema, 'members__change');
        if ($schema->hasTable('members__field')) {
            $this->dropColumnIfExists($schema->getTable('members__field'), 'member_editable');
        }
    }
}
