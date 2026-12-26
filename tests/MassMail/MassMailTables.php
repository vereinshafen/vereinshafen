<?php

namespace Vereinshafen\Core\Tests\MassMail;

/** For a MassMailTestCase: what the module stores and what it sends. */
trait MassMailTables
{
    /**
     * The mailings, their recipients, the outbox and the queue, each table as a sorted list of its rows.
     *
     * @return array<string, list<string>>
     */
    protected static function massMailState(): array
    {
        $state = [];
        foreach (['mass_mail__mailing', 'mass_mail__recipient', 'core__mail_message', 'core__messenger_messages'] as $table) {
            $rows = array_map(static fn(array $row): string => (string) json_encode($row), self::connection()->fetchAllAssociative('SELECT * FROM ' . $table));
            sort($rows);
            $state[$table] = $rows;
        }

        return $state;
    }
}
