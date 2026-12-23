<?php

namespace Vereinshafen\MassMail\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vereinshafen\Core\Mail\MailHtml;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261225000000 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'The text of a mailing as HTML.';
    }

    public function up(Schema $schema): void
    {
    }

    public function postUp(Schema $schema): void
    {
        foreach ($this->connection->fetchAllAssociative('SELECT id, body FROM mass_mail__mailing') as $row) {
            $this->connection->update('mass_mail__mailing', ['body' => MailHtml::fromText((string) $row['body'])], ['id' => $row['id']]);
        }
    }

    public function down(Schema $schema): void
    {
    }
}
