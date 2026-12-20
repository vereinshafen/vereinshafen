<?php

namespace Vereinshafen\MassMail\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261222000000 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'Mailings and their recipients.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'mass_mail__mailing', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'subject', Types::STRING, ['length' => 255]);
            $this->ensureColumn($table, 'body', Types::TEXT);
            $this->ensureColumn($table, 'filter', Types::JSON);
            $this->ensureColumn($table, 'state', Types::STRING, ['length' => 20]);
            $this->ensureColumn($table, 'created_at', Types::DATETIME_IMMUTABLE);
            $this->ensureColumn($table, 'created_by', Types::STRING, ['length' => 190]);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
        });

        $this->ensureTable($schema, 'mass_mail__recipient', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'mailing_id', Types::INTEGER);
            $this->ensureColumn($table, 'member_id', Types::INTEGER, ['notnull' => false]);
            $this->ensureColumn($table, 'name', Types::STRING, ['length' => 201, 'notnull' => false]);
            $this->ensureColumn($table, 'email', Types::STRING, ['length' => 190, 'notnull' => false]);
            $this->ensureColumn($table, 'state', Types::STRING, ['length' => 20]);
            $this->ensureColumn($table, 'mail_message_id', Types::INTEGER, ['notnull' => false]);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
            $this->ensureIndex($table, ['mailing_id', 'member_id'], 'uniq_mass_mail__recipient_member', true);
            $this->ensureIndex($table, ['member_id'], 'idx_mass_mail__recipient_member');
            $this->ensureIndex($table, ['mail_message_id'], 'idx_mass_mail__recipient_mail');
            $this->ensureForeignKey($table, 'mass_mail__mailing', ['mailing_id'], ['id'], 'fk_mass_mail__recipient_mailing', ['onDelete' => 'CASCADE']);
            $this->ensureForeignKey($table, 'members__member', ['member_id'], ['id'], 'fk_mass_mail__recipient_member', ['onDelete' => 'SET NULL']);
        });
    }

    public function down(Schema $schema): void
    {
        $this->dropTableIfExists($schema, 'mass_mail__recipient');
        $this->dropTableIfExists($schema, 'mass_mail__mailing');
    }
}
