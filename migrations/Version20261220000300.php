<?php

namespace Vereinshafen\Core\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261220000300 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'The outbox: every mail of the application.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'core__mail_message', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'recipient', Types::STRING, ['length' => 600]);
            $this->ensureColumn($table, 'subject', Types::STRING, ['length' => 255]);
            $this->ensureColumn($table, 'body', Types::TEXT);
            $this->ensureColumn($table, 'state', Types::STRING, ['length' => 20]);
            $this->ensureColumn($table, 'error', Types::TEXT, ['notnull' => false]);
            $this->ensureColumn($table, 'attempts', Types::INTEGER, ['default' => 0]);
            $this->ensureColumn($table, 'reference', Types::STRING, ['length' => 190, 'notnull' => false]);
            $this->ensureColumn($table, 'created_at', Types::DATETIME_IMMUTABLE);
            $this->ensureColumn($table, 'claimed_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
            $this->ensureColumn($table, 'sent_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
            $this->ensureIndex($table, ['state', 'claimed_at'], 'idx_core__mail_message_state');
        });
    }

    public function down(Schema $schema): void
    {
        $this->dropTableIfExists($schema, 'core__mail_message');
    }
}
