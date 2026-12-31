<?php

namespace Vereinshafen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231130000_CreateSetting extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $table = $schema->createTable('setting');
        $table->addColumn('name', Types::STRING, ['length' => 255]);
        $table->addColumn('value', Types::TEXT);
        $table->setPrimaryKey(['name']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('setting');
    }
}
