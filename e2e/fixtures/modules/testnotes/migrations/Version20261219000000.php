<?php

namespace Vereinshafen\Fixture\TestNotes\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261219000000 extends AbstractOwnedMigration
{
    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'testnotes__note', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'text', Types::STRING, ['length' => 255]);
            $this->ensureColumn($table, 'created_at', Types::DATETIME_IMMUTABLE);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
        });
    }

    public function down(Schema $schema): void
    {
        $this->dropTableIfExists($schema, 'testnotes__note');
    }
}
