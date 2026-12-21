<?php

namespace Vereinshafen\Login\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261225000000 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'Login accounts and tokens of members.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'login__account', function ($table): void {
            $this->ensureColumn($table, 'member_id', Types::INTEGER);
            $this->ensureColumn($table, 'password_hash', Types::STRING, ['length' => 255, 'notnull' => false]);
            $this->ensureColumn($table, 'password_set_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
            $this->ensureColumn($table, 'created_at', Types::DATETIME_IMMUTABLE);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['member_id']);
            }
        });

        $this->ensureTable($schema, 'login__token', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'member_id', Types::INTEGER);
            $this->ensureColumn($table, 'purpose', Types::STRING, ['length' => 20]);
            $this->ensureColumn($table, 'token_hash', Types::STRING, ['length' => 64]);
            $this->ensureColumn($table, 'expires_at', Types::DATETIME_IMMUTABLE);
            $this->ensureColumn($table, 'used_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
            $this->ensureIndex($table, ['token_hash'], 'uniq_login__token_hash', true);
            $this->ensureIndex($table, ['member_id'], 'idx_login__token_member');
        });
    }

    public function down(Schema $schema): void
    {
        $this->dropTableIfExists($schema, 'login__token');
        $this->dropTableIfExists($schema, 'login__account');
    }
}
