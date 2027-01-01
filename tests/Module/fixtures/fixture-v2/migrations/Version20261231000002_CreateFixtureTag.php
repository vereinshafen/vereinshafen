<?php

namespace Vereinshafen\Fixture\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261231000002_CreateFixtureTag extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $schema->createTable('fixture_tag')->addColumn('name', Types::STRING, ['length' => 255]);
    }

    // Logs the run and lasts a second, so that runs started together overlap.
    public function postUp(Schema $schema): void
    {
        $this->connection->insert('fixture_run_log', ['version' => self::class]);
        sleep(1);
    }
}
