<?php

namespace Vereinshafen\Core\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261221000000 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'The lock table of step runs and background work.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'core__lock', function ($table): void {
            $this->ensureColumn($table, 'key_id', Types::STRING, ['length' => 64]);
            $this->ensureColumn($table, 'key_token', Types::STRING, ['length' => 44]);
            $this->ensureColumn($table, 'key_expiration', Types::INTEGER, ['unsigned' => true]);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['key_id']);
            }
        });
    }

    public function down(Schema $schema): void
    {
        $this->dropTableIfExists($schema, 'core__lock');
    }
}
