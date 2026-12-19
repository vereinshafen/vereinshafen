<?php

namespace Vereinshafen\Fixture\Foreign\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

/** Must be refused: changes a table of the core beside creating its own. */
final class Version20261219000000 extends AbstractOwnedMigration
{
    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'foreign__item', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
        });
        $this->ensureColumn($schema->getTable('core__area'), 'foreign_note', Types::STRING, ['length' => 100, 'notnull' => false]);
    }
}
