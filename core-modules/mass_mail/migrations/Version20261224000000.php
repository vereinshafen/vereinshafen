<?php

namespace Vereinshafen\MassMail\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261224000000 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'The files attached to a mailing.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'mass_mail__attachment', function ($table): void {
            $this->ensureColumn($table, 'mailing_id', Types::INTEGER);
            $this->ensureColumn($table, 'file_id', Types::INTEGER);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['mailing_id', 'file_id']);
            }
            $this->ensureIndex($table, ['file_id'], 'idx_mass_mail__attachment_file');
            $this->ensureForeignKey($table, 'mass_mail__mailing', ['mailing_id'], ['id'], 'fk_mass_mail__attachment_mailing', ['onDelete' => 'CASCADE']);
            $this->ensureForeignKey($table, 'core__file', ['file_id'], ['id'], 'fk_mass_mail__attachment_file');
        });
    }

    public function down(Schema $schema): void
    {
        $this->dropTableIfExists($schema, 'mass_mail__attachment');
    }
}
