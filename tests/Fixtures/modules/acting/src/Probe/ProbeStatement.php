<?php

namespace Vereinshafen\Fixture\Acting\Probe;

use Closure;
use Doctrine\DBAL\Driver\Middleware\AbstractStatementMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;

final class ProbeStatement extends AbstractStatementMiddleware
{
    /** @param Closure(string): void $record */
    public function __construct(Statement $statement, private readonly string $sql, private readonly Closure $record)
    {
        parent::__construct($statement);
    }

    public function execute(): Result
    {
        $result = parent::execute();
        ($this->record)($this->sql);

        return $result;
    }
}
