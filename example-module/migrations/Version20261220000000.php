<?php

namespace Vereinshafen\Example\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261220000000 extends AbstractOwnedMigration
{
    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'example__remark', function ($table): void {
            $this->ensureColumn($table, 'member_id', Types::INTEGER);
            $this->ensureColumn($table, 'text', Types::STRING, ['length' => 255]);
            if (!$table->getPrimaryKey()) {
                $table->setPrimaryKey(['member_id']);
            }
        });
    }

    public function down(Schema $schema): void
    {
        $this->dropTableIfExists($schema, 'example__remark');
    }
}
