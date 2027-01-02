<?php

namespace Vereinshafen\Places\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * The area of a place without a foreign key to the table of the core (Q11 is open).
 */
final class Version20270102120000_CreatePlacesPlace extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $table = $schema->createTable('places_place');
        $table->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $table->addColumn('name', Types::STRING, ['length' => 255]);
        $table->addColumn('area_id', Types::INTEGER);
        $table->setPrimaryKey(['id']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('places_place');
    }
}
