<?php

namespace Vereinshafen\Core\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261201000000 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'The administrator of the installation.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'core__admin', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => false]);
            $this->ensureColumn($table, 'username', Types::STRING, ['length' => 100]);
            $this->ensureColumn($table, 'email', Types::STRING, ['length' => 255]);
            $this->ensureColumn($table, 'password_hash', Types::STRING, ['length' => 255]);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
            $this->ensureIndex($table, ['username'], 'uniq_core__admin_username', true);
            $this->ensureIndex($table, ['email'], 'uniq_core__admin_email', true);
        });
    }

    public function down(Schema $schema): void
    {
        $this->dropTableIfExists($schema, 'core__admin');
    }
}
