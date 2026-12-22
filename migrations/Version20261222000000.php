<?php

namespace Vereinshafen\Core\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261222000000 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'The administrator has no user name: the login is the e-mail address.';
    }

    public function up(Schema $schema): void
    {
        if (!$schema->hasTable('core__admin')) {
            return;
        }
        $table = $schema->getTable('core__admin');
        $this->dropIndexIfExists($table, 'uniq_core__admin_username');
        $this->dropColumnIfExists($table, 'username');
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('core__admin');
        $this->ensureColumn($table, 'username', Types::STRING, ['length' => 100, 'default' => '']);
        $this->ensureIndex($table, ['username'], 'uniq_core__admin_username', true);
    }
}
