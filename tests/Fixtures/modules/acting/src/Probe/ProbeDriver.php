<?php

namespace Vereinshafen\Fixture\Acting\Probe;

use Closure;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use SensitiveParameter;

final class ProbeDriver extends AbstractDriverMiddleware
{
    /** @param Closure(string): void $record */
    public function __construct(Driver $driver, private readonly Closure $record)
    {
        parent::__construct($driver);
    }

    public function connect(#[SensitiveParameter] array $params): Driver\Connection
    {
        return new ProbeConnection(parent::connect($params), $this->record);
    }
}
