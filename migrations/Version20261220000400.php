<?php

namespace Vereinshafen\Core\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261220000400 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'The file storage: one row per stored file.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'core__file', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'owner', Types::STRING, ['length' => 64]);
            $this->ensureColumn($table, 'original_name', Types::STRING, ['length' => 255]);
            $this->ensureColumn($table, 'stored_name', Types::STRING, ['length' => 64]);
            $this->ensureColumn($table, 'mime_type', Types::STRING, ['length' => 255]);
            $this->ensureColumn($table, 'size', Types::BIGINT);
            $this->ensureColumn($table, 'sha256', Types::STRING, ['length' => 64]);
            $this->ensureColumn($table, 'created_at', Types::DATETIME_IMMUTABLE);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
        });
    }

    public function down(Schema $schema): void
    {
        $this->dropTableIfExists($schema, 'core__file');
    }
}
