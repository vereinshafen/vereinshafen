<?php

namespace Vereinshafen\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231120000_CreateScheduledTask extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $table = $schema->createTable('scheduled_task');
        $table->addColumn('name', Types::STRING, ['length' => 255]);
        $table->addColumn('last_run_at', Types::DATETIME_IMMUTABLE);
        $table->setPrimaryKey(['name']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('scheduled_task');
    }
}
