<?php

namespace Vereinshafen\Core\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261225000000 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'Mails with a login link: confidential flag of a mail.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureColumn($schema->getTable('core__mail_message'), 'confidential', Types::BOOLEAN, ['default' => false]);
    }

    public function down(Schema $schema): void
    {
        $this->dropColumnIfExists($schema->getTable('core__mail_message'), 'confidential');
    }
}
