<?php

namespace Vereinshafen\Finance\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261225000000 extends AbstractOwnedMigration
{
    private const array STARTER = [
        'income' => ['Mitgliedsbeiträge', 'Spenden', 'Zuschüsse', 'Getränke- und Speisenverkauf', 'Standeinnahmen', 'Sonstige Einnahmen'],
        'expense' => ['Wareneinkauf', 'Raumkosten', 'Künstler und Technik', 'Werbung', 'Druck und Büro', 'Versicherungen', 'Gebühren', 'Sonstige Ausgaben'],
    ];

    public function getDescription(): string
    {
        return 'Accounts and categories of the finances, with the starter list of categories.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'finance__account', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'name', Types::STRING, ['length' => 100]);
            $this->ensureColumn($table, 'kind', Types::STRING, ['length' => 20]);
            $this->ensureColumn($table, 'area_id', Types::INTEGER);
            $this->ensureColumn($table, 'opening_balance_cents', Types::BIGINT);
            $this->ensureColumn($table, 'opening_date', Types::DATE_IMMUTABLE);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
            $this->ensureIndex($table, ['name'], 'uniq_finance__account_name', true);
            $this->ensureIndex($table, ['area_id'], 'idx_finance__account_area');
            $this->ensureForeignKey($table, 'core__area', ['area_id'], ['id'], 'fk_finance__account_area');
        });

        $this->ensureTable($schema, 'finance__category', function ($table): void {
            $this->ensureColumn($table, 'id', Types::INTEGER, ['autoincrement' => true]);
            $this->ensureColumn($table, 'name', Types::STRING, ['length' => 100]);
            $this->ensureColumn($table, 'kind', Types::STRING, ['length' => 20]);
            $this->ensureColumn($table, 'sphere', Types::STRING, ['length' => 20, 'notnull' => false]);
            $this->ensureColumn($table, 'position', Types::INTEGER);
            $this->ensureColumn($table, 'archived_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['id']);
            }
            $this->ensureIndex($table, ['kind', 'name'], 'uniq_finance__category_name', true);
        });
    }

    public function postUp(Schema $schema): void
    {
        if ((int) $this->connection->fetchOne('SELECT COUNT(*) FROM finance__category') > 0) {
            return;
        }
        foreach (self::STARTER as $kind => $names) {
            foreach ($names as $index => $name) {
                $this->connection->insert('finance__category', ['name' => $name, 'kind' => $kind, 'position' => $index + 1]);
            }
        }
    }

    public function down(Schema $schema): void
    {
        $this->dropTableIfExists($schema, 'finance__category');
        $this->dropTableIfExists($schema, 'finance__account');
    }
}
