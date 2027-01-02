<?php

namespace Vereinshafen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20270101120100_CreateSessions extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $table = $schema->createTable('sessions');
        $table->addColumn('sess_id', Types::STRING, ['length' => 128]);
        $table->addColumn('sess_data', Types::BLOB);
        $table->addColumn('sess_lifetime', Types::INTEGER);
        $table->addColumn('sess_time', Types::INTEGER);
        $table->setPrimaryKey(['sess_id']);
        $table->addIndex(['sess_lifetime'], 'sess_lifetime_idx');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('sessions');
    }
}
