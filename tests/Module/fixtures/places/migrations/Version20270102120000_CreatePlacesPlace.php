<?php

namespace Vereinshafen\Ablage\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102120000_CreatePlacesPlace extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $table = $schema->createTable('places_place');
        $table->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $table->addColumn('name', Types::STRING, ['length' => 255]);
        $table->addColumn('area_id', Types::INTEGER);
        $table->addColumn('keeper_id', Types::INTEGER, ['notnull' => false]);
        $table->addColumn('keeper_role_id', Types::INTEGER, ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addForeignKeyConstraint('area', ['area_id'], ['id']);
        $table->addForeignKeyConstraint('app_user', ['keeper_id'], ['id']);
        $table->addForeignKeyConstraint('role', ['keeper_role_id'], ['id']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('places_place');
    }
}
