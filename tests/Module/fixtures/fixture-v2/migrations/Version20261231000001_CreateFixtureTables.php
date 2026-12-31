<?php

namespace Vereinshafen\Fixture\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231000001_CreateFixtureTables extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $schema->createTable('fixture_note')->addColumn('text', Types::STRING, ['length' => 255]);
        $schema->createTable('fixture_run_log')->addColumn('version', Types::STRING, ['length' => 255]);
    }

    // Logs the run and lasts a second, so that runs started together overlap.
    public function postUp(Schema $schema): void
    {
        $this->connection->insert('fixture_run_log', ['version' => self::class]);
        sleep(1);
    }
}
