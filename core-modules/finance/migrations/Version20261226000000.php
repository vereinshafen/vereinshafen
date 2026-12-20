<?php

namespace Vereinshafen\Finance\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261226000000 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'Bookings, their parts and the intakes of the finances.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'finance__booking', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'account_id', Types::INTEGER, ['notnull' => false]);
            $this->ensureColumn($table, 'kind', Types::STRING, ['length' => 20]);
            $this->ensureColumn($table, 'booked_on', Types::DATE_IMMUTABLE);
            $this->ensureColumn($table, 'amount_cents', Types::BIGINT);
            $this->ensureColumn($table, 'counterparty', Types::STRING, ['length' => 190]);
            $this->ensureColumn($table, 'purpose', Types::TEXT);
            $this->ensureColumn($table, 'transfer_partner_id', Types::INTEGER, ['notnull' => false]);
            $this->ensureColumn($table, 'created_at', Types::DATETIME_IMMUTABLE);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
            $this->ensureIndex($table, ['transfer_partner_id'], 'uniq_finance__booking_partner', true);
            $this->ensureIndex($table, ['account_id'], 'idx_finance__booking_account');
            $this->ensureForeignKey($table, 'finance__account', ['account_id'], ['id'], 'fk_finance__booking_account');
            $this->ensureForeignKey($table, 'finance__booking', ['transfer_partner_id'], ['id'], 'fk_finance__booking_partner');
        });

        $this->ensureTable($schema, 'finance__booking_part', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'booking_id', Types::INTEGER);
            $this->ensureColumn($table, 'area_id', Types::INTEGER);
            $this->ensureColumn($table, 'category_id', Types::INTEGER, ['notnull' => false]);
            $this->ensureColumn($table, 'amount_cents', Types::BIGINT);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
            $this->ensureIndex($table, ['booking_id'], 'idx_finance__booking_part_booking');
            $this->ensureIndex($table, ['area_id'], 'idx_finance__booking_part_area');
            $this->ensureIndex($table, ['category_id'], 'idx_finance__booking_part_category');
            $this->ensureForeignKey($table, 'finance__booking', ['booking_id'], ['id'], 'fk_finance__booking_part_booking', ['onDelete' => 'CASCADE']);
            $this->ensureForeignKey($table, 'core__area', ['area_id'], ['id'], 'fk_finance__booking_part_area');
            $this->ensureForeignKey($table, 'finance__category', ['category_id'], ['id'], 'fk_finance__booking_part_category');
        });

        $this->ensureTable($schema, 'finance__intake', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'account_id', Types::INTEGER);
            $this->ensureColumn($table, 'source', Types::STRING, ['length' => 50]);
            $this->ensureColumn($table, 'file_name', Types::STRING, ['length' => 255]);
            $this->ensureColumn($table, 'created_at', Types::DATETIME_IMMUTABLE);
            $this->ensureColumn($table, 'created_by', Types::STRING, ['length' => 190]);
            $this->ensureColumn($table, 'closing_balance_cents', Types::BIGINT, ['notnull' => false]);
            $this->ensureColumn($table, 'closing_date', Types::DATE_IMMUTABLE, ['notnull' => false]);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
            $this->ensureIndex($table, ['account_id'], 'idx_finance__intake_account');
            $this->ensureForeignKey($table, 'finance__account', ['account_id'], ['id'], 'fk_finance__intake_account');
        });
    }

    public function down(Schema $schema): void
    {
        $this->dropTableIfExists($schema, 'finance__intake');
        $this->dropTableIfExists($schema, 'finance__booking_part');
        $this->dropTableIfExists($schema, 'finance__booking');
    }
}
