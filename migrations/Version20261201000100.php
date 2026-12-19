<?php

namespace Vereinshafen\Core\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261201000100 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'The settings of the installation.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'core__setting', function ($table): void {
            $this->ensureColumn($table, 'name', Types::STRING, ['length' => 190]);
            $this->ensureColumn($table, 'value', Types::TEXT);
            $this->ensureColumn($table, 'secret', Types::BOOLEAN, ['default' => false]);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['name']);
            }
        });
    }

    public function down(Schema $schema): void
    {
        $this->dropTableIfExists($schema, 'core__setting');
    }
}
