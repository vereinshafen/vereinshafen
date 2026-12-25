<?php

namespace Vereinshafen\Fixture\Acting\Probe;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsMiddleware;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

/**
 * Records who acts at every write to the database. Below the priority of the
 * test bundle's static connection, so it wraps that connection anew in every kernel.
 */
#[AsMiddleware(priority: -100)]
final readonly class WriteProbe implements Middleware
{
    /** The log is fetched when the first statement runs: who acts depends on services that need the connection. */
    public function __construct(#[AutowireLocator([ActorLog::class])] private ContainerInterface $services)
    {
    }

    public function wrap(Driver $driver): Driver
    {
        return new ProbeDriver($driver, $this->record(...));
    }

    private function record(string $sql): void
    {
        $log = $this->services->get(ActorLog::class);
        if ($log instanceof ActorLog) {
            $log->statement($sql);
        }
    }
}
