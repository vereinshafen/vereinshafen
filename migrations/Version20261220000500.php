<?php

namespace Vereinshafen\Core\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261220000500 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'The files attached to the mails of the outbox.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'core__mail_attachment', function ($table): void {
            $this->ensureColumn($table, 'message_id', Types::INTEGER);
            $this->ensureColumn($table, 'file_id', Types::INTEGER);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['message_id', 'file_id']);
            }
            $this->ensureIndex($table, ['file_id'], 'idx_core__mail_attachment_file');
            $this->ensureForeignKey($table, 'core__mail_message', ['message_id'], ['id'], 'fk_core__mail_attachment_message', ['onDelete' => 'CASCADE']);
            $this->ensureForeignKey($table, 'core__file', ['file_id'], ['id'], 'fk_core__mail_attachment_file');
        });
    }

    public function down(Schema $schema): void
    {
        $this->dropTableIfExists($schema, 'core__mail_attachment');
    }
}
