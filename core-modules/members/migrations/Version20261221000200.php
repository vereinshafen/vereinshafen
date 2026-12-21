<?php

namespace Vereinshafen\Members\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Vereinshafen\Core\Schema\AbstractOwnedMigration;

final class Version20261221000200 extends AbstractOwnedMigration
{
    public function getDescription(): string
    {
        return 'Unique key of the e-mail address of a member.';
    }

    public function up(Schema $schema): void
    {
        $this->ensureTable($schema, 'members__member', function ($table): void {
            $this->ensureColumn($table, 'email_key', Types::STRING, ['length' => 190, 'notnull' => false]);
            $this->ensureIndex($table, ['email_key'], 'uniq_members__member_email_key', true);
        });
    }

    /** The first member (by id) with an address keeps the key; a later one with the same address stays without it. */
    public function postUp(Schema $schema): void
    {
        $seen = [];
        /** @var list<array{id: int|string, email: string}> $rows */
        $rows = $this->connection->fetchAllAssociative('SELECT id, email FROM members__member WHERE email IS NOT NULL AND email_key IS NULL ORDER BY id');
        foreach ($rows as $row) {
            $key = mb_strtolower(trim($row['email']));
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $this->connection->executeStatement('UPDATE members__member SET email_key = ? WHERE id = ?', [$key, $row['id']]);
        }
    }

    public function down(Schema $schema): void
    {
        if ($schema->hasTable('members__member')) {
            $table = $schema->getTable('members__member');
            if ($table->hasIndex('uniq_members__member_email_key')) {
                $table->dropIndex('uniq_members__member_email_key');
            }
            $this->dropColumnIfExists($table, 'email_key');
        }
    }
}
