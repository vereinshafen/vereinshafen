<?php

namespace Vereinshafen\Core\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261220000100 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'The time of the last run of every scheduled task.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'core__task_run', function ($table): void {
            $this->ensureColumn($table, 'key', Types::STRING, ['length' => 190]);
            $this->ensureColumn($table, 'last_run_at', Types::DATETIME_IMMUTABLE);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['key']);
            }
        });
    }

    public function down(Schema $schema): void
    {
        $this->dropTableIfExists($schema, 'core__task_run');
    }
}
