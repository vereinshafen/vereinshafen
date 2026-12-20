<?php

namespace Vereinshafen\Core\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261220000000 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'The queue of the background work (table of the Doctrine transport).';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'core__messenger_messages', function ($table): void {
            $this->ensureColumn($table, 'id', Types::BIGINT, ['autoincrement' => true]);
            $this->ensureColumn($table, 'body', Types::TEXT);
            $this->ensureColumn($table, 'headers', Types::TEXT);
            $this->ensureColumn($table, 'queue_name', Types::STRING, ['length' => 190]);
            $this->ensureColumn($table, 'created_at', Types::DATETIME_IMMUTABLE);
            $this->ensureColumn($table, 'available_at', Types::DATETIME_IMMUTABLE);
            $this->ensureColumn($table, 'delivered_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
            // The name the Doctrine transport declares, not the naming convention of the project.
            $this->ensureIndex($table, ['queue_name', 'available_at', 'delivered_at', 'id'], 'IDX_DF03D77DFB7336F0E3BD61CE16BA31DBBF396750');
        });
    }

    public function down(Schema $schema): void
    {
        $this->dropTableIfExists($schema, 'core__messenger_messages');
    }
}
