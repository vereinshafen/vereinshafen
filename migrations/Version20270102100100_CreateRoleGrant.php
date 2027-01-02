<?php

namespace Vereinshafen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102100100_CreateRoleGrant extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $table = $schema->createTable('role_grant');
        $table->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $table->addColumn('user_id', Types::INTEGER);
        $table->addColumn('role_id', Types::INTEGER);
        $table->addColumn('area_id', Types::INTEGER, ['notnull' => false]);
        $table->setPrimaryKey(['id']);
        $table->addForeignKeyConstraint('app_user', ['user_id'], ['id'], ['onDelete' => 'CASCADE']);
        $table->addForeignKeyConstraint('role', ['role_id'], ['id'], ['onDelete' => 'CASCADE']);
        $table->addForeignKeyConstraint('area', ['area_id'], ['id']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('role_grant');
    }
}
