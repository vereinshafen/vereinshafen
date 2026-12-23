<?php

namespace Vereinshafen\Core\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Mail\MailHtml;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261224000000 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'Formatted mails: html, test and frame of a mail; edited templates as HTML.';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('core__mail_message');
        $this->ensureColumn($table, 'html', Types::TEXT, ['notnull' => false]);
        $this->ensureColumn($table, 'test', Types::BOOLEAN, ['default' => false]);
        $this->ensureColumn($table, 'frame', Types::TEXT, ['notnull' => false]);
    }

    public function postUp(Schema $schema): void
    {
        $key = $this->connection->quoteSingleIdentifier('key');
        foreach ($this->connection->fetchAllAssociative('SELECT ' . $key . ' AS k, body FROM core__mail_template') as $row) {
            $this->connection->update('core__mail_template', ['body' => MailHtml::fromText((string) $row['body'])], [$key => $row['k']]);
        }
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('core__mail_message');
        foreach (['html', 'test', 'frame'] as $column) {
            $this->dropColumnIfExists($table, $column);
        }
    }
}
