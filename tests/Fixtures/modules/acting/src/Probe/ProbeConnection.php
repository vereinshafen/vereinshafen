<?php

namespace Vereinshafen\Fixture\Acting\Probe;

use Closure;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;

final class ProbeConnection extends AbstractConnectionMiddleware
{
    /** @param Closure(string): void $record */
    public function __construct(Connection $connection, private readonly Closure $record)
    {
        parent::__construct($connection);
    }

    public function prepare(string $sql): Statement
    {
        return new ProbeStatement(parent::prepare($sql), $sql, $this->record);
    }

    public function query(string $sql): Result
    {
        $result = parent::query($sql);
        ($this->record)($sql);

        return $result;
    }

    public function exec(string $sql): int|string
    {
        $count = parent::exec($sql);
        ($this->record)($sql);

        return $count;
    }
}
