<?php

namespace Vereinshafen\Fixture\Task;

use Doctrine\ORM\EntityManagerInterface;
use Vereinshafen\Schedule\Api\ScheduledTask;

/** Clears the entity manager, as an import in batches does. */
final readonly class NotingTask implements ScheduledTask
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function cronExpression(): string
    {
        return '0 3 * * *';
    }

    public function run(): void
    {
        TaskFiles::noteRun('NotingTask');
        $this->entityManager->clear();
    }
}
