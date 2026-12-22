<?php

namespace Vereinshafen\Core\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261223000000 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'The arrangement of the dashboard widgets per account.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'core__dashboard_layout', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'principal_key', Types::STRING, ['length' => 100]);
            $this->ensureColumn($table, 'widget_key', Types::STRING, ['length' => 150]);
            $this->ensureColumn($table, 'position', Types::INTEGER);
            $this->ensureColumn($table, 'hidden', Types::BOOLEAN, ['default' => false]);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
            $this->ensureIndex($table, ['principal_key', 'widget_key'], 'uniq_core__dashboard_layout_widget', true);
        });
    }

    public function down(Schema $schema): void
    {
        $this->dropTableIfExists($schema, 'core__dashboard_layout');
    }
}
