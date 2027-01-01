<?php

namespace Vereinshafen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101120000_CreateAppUser extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $table = $schema->createTable('app_user');
        $table->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $table->addColumn('email', Types::STRING, ['length' => 255]);
        $table->addColumn('password', Types::STRING, ['length' => 255, 'notnull' => false]);
        $table->addColumn('administrator', Types::BOOLEAN);
        $table->addColumn('locked', Types::BOOLEAN);
        $table->addColumn('theme', Types::STRING, ['length' => 5, 'notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['email']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('app_user');
    }
}
