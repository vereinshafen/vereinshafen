<?php

namespace Vereinshafen\Fixture\Alpha\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261219000000 extends AbstractOwnedMigration
{
    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'alpha__item', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'name', Types::STRING, ['length' => 100]);
            $this->ensureColumn($table, 'area_id', Types::INTEGER, ['notnull' => false]);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
            $this->ensureIndex($table, ['name'], 'idx_alpha__item_name');
            $this->ensureIndex($table, ['area_id'], 'idx_alpha__item_area');
            $this->ensureForeignKey($table, 'core__area', ['area_id'], ['id'], 'fk_alpha__item_area');
        });
    }

    public function down(Schema $schema): void
    {
        $this->dropTableIfExists($schema, 'alpha__item');
    }
}
