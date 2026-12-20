<?php

namespace Vereinshafen\MassMail\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261223000000 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'End of a mailing.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'mass_mail__mailing', function ($table): void {
            $this->ensureColumn($table, 'finished_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        });
    }

    public function postUp(Schema $schema): void
    {
        $this->connection->executeStatement("UPDATE mass_mail__mailing SET finished_at = created_at WHERE state = 'done' AND finished_at IS NULL");
    }

    public function down(Schema $schema): void
    {
        if ($schema->hasTable('mass_mail__mailing')) {
            $this->dropColumnIfExists($schema->getTable('mass_mail__mailing'), 'finished_at');
        }
    }
}
