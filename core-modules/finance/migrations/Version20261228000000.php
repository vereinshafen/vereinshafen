<?php

namespace Vereinshafen\Finance\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261228000000 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'Identifier of an account and the columns of the import of bookings.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'finance__account', function ($table): void {
            $this->ensureColumn($table, 'identifier', Types::STRING, ['length' => 100, 'notnull' => false]);
        });

        $this->ensureTable($schema, 'finance__booking', function ($table): void {
            $this->ensureColumn($table, 'value_on', Types::DATE_IMMUTABLE, ['notnull' => false]);
            $this->ensureColumn($table, 'counterparty_account', Types::STRING, ['length' => 100, 'default' => '']);
            $this->ensureColumn($table, 'external_id', Types::STRING, ['length' => 100, 'notnull' => false]);
            $this->ensureColumn($table, 'intake_id', Types::INTEGER, ['notnull' => false]);
            $this->ensureIndex($table, ['account_id', 'external_id'], 'uniq_finance__booking_external', true);
            $this->ensureIndex($table, ['intake_id'], 'idx_finance__booking_intake');
            $this->ensureForeignKey($table, 'finance__intake', ['intake_id'], ['id'], 'fk_finance__booking_intake');
        });

        $this->ensureTable($schema, 'finance__intake', function ($table): void {
            $this->ensureColumn($table, 'file_id', Types::INTEGER, ['notnull' => false]);
            $this->ensureIndex($table, ['file_id'], 'idx_finance__intake_file');
            $this->ensureForeignKey($table, 'core__file', ['file_id'], ['id'], 'fk_finance__intake_file');
        });
    }

    public function down(Schema $schema): void
    {
        $booking = $schema->getTable('finance__booking');
        foreach (['fk_finance__booking_intake'] as $name) {
            if ($booking->hasForeignKey($name)) {
                $booking->removeForeignKey($name);
            }
        }
        foreach (['uniq_finance__booking_external', 'idx_finance__booking_intake'] as $name) {
            if ($booking->hasIndex($name)) {
                $booking->dropIndex($name);
            }
        }
        foreach (['value_on', 'counterparty_account', 'external_id', 'intake_id'] as $column) {
            $this->dropColumnIfExists($booking, $column);
        }
        $intake = $schema->getTable('finance__intake');
        if ($intake->hasForeignKey('fk_finance__intake_file')) {
            $intake->removeForeignKey('fk_finance__intake_file');
        }
        if ($intake->hasIndex('idx_finance__intake_file')) {
            $intake->dropIndex('idx_finance__intake_file');
        }
        $this->dropColumnIfExists($intake, 'file_id');
        $this->dropColumnIfExists($schema->getTable('finance__account'), 'identifier');
    }
}
