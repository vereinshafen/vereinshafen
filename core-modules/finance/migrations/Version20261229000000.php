<?php

namespace Vereinshafen\Finance\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261229000000 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'Categories and bookings that need no receipt.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'finance__category', function ($table): void {
            $this->ensureColumn($table, 'no_receipts', Types::BOOLEAN, ['default' => false]);
        });
        $this->ensureTable($schema, 'finance__booking', function ($table): void {
            $this->ensureColumn($table, 'no_receipt', Types::BOOLEAN, ['default' => false]);
        });
    }

    public function postUp(Schema $schema): void
    {
        $this->connection->update('finance__category', ['no_receipts' => true], ['name' => 'Mitgliedsbeiträge', 'kind' => 'income'], ['no_receipts' => Types::BOOLEAN]);
    }

    public function down(Schema $schema): void
    {
        $this->dropColumnIfExists($schema->getTable('finance__category'), 'no_receipts');
        $this->dropColumnIfExists($schema->getTable('finance__booking'), 'no_receipt');
    }
}
