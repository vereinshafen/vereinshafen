<?php

namespace Vereinshafen\Core\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261220000200 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'The mail texts the administrator changed.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'core__mail_template', function ($table): void {
            $this->ensureColumn($table, 'template_key', Types::STRING, ['length' => 190]);
            $this->ensureColumn($table, 'subject', Types::STRING, ['length' => 255]);
            $this->ensureColumn($table, 'body', Types::TEXT);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['template_key']);
            }
        });
    }

    public function down(Schema $schema): void
    {
        $this->dropTableIfExists($schema, 'core__mail_template');
    }
}
