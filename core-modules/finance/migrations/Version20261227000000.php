<?php

namespace Vereinshafen\Finance\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261227000000 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'Receipts, closed years and the change log of bookings.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'finance__receipt', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'booking_id', Types::INTEGER);
            $this->ensureColumn($table, 'file_id', Types::INTEGER);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
            $this->ensureIndex($table, ['booking_id'], 'idx_finance__receipt_booking');
            $this->ensureIndex($table, ['file_id'], 'uniq_finance__receipt_file', true);
            $this->ensureForeignKey($table, 'finance__booking', ['booking_id'], ['id'], 'fk_finance__receipt_booking');
            $this->ensureForeignKey($table, 'core__file', ['file_id'], ['id'], 'fk_finance__receipt_file');
        });

        $this->ensureTable($schema, 'finance__closed_year', function ($table): void {
            $this->ensureColumn($table, 'year', Types::INTEGER);
            $this->ensureColumn($table, 'closed_at', Types::DATETIME_IMMUTABLE);
            $this->ensureColumn($table, 'closed_by', Types::STRING, ['length' => 190]);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['year']);
            }
        });

        $this->ensureTable($schema, 'finance__year_guard', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
        });

        $this->ensureTable($schema, 'finance__booking_log', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'booking_id', Types::INTEGER);
            $this->ensureColumn($table, 'at', Types::DATETIME_IMMUTABLE);
            $this->ensureColumn($table, 'principal_key', Types::STRING, ['length' => 190]);
            $this->ensureColumn($table, 'action', Types::STRING, ['length' => 30]);
            $this->ensureColumn($table, 'before', Types::JSON, ['notnull' => false]);
            $this->ensureColumn($table, 'after', Types::JSON, ['notnull' => false]);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
            $this->ensureIndex($table, ['booking_id'], 'idx_finance__booking_log_booking');
            $this->ensureForeignKey($table, 'finance__booking', ['booking_id'], ['id'], 'fk_finance__booking_log_booking');
        });
    }

    public function postUp(Schema $schema): void
    {
        if ((int) $this->connection->fetchOne('SELECT COUNT(*) FROM finance__year_guard') > 0) {
            return;
        }
        $this->connection->insert('finance__year_guard', ['id' => 1]);
    }

    public function down(Schema $schema): void
    {
        $this->dropTableIfExists($schema, 'finance__booking_log');
        $this->dropTableIfExists($schema, 'finance__year_guard');
        $this->dropTableIfExists($schema, 'finance__closed_year');
        $this->dropTableIfExists($schema, 'finance__receipt');
    }
}
