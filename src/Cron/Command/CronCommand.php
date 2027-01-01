<?php

namespace Vereinshafen\Cron\Command;

use Cron\CronExpression;
use DateTimeImmutable;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Lock\LockFactory;
use Throwable;
use Vereinshafen\Cron\Api\ScheduledTaskInterface;
use Vereinshafen\Cron\Entity\ScheduledTask;
use Vereinshafen\Module\PendingMigrationRunner;

#[AsCommand(name: 'app:cron', description: 'Runs the scheduled tasks that are due; started every minute')]
final class CronCommand extends Command
{
    /**
     * @param iterable<ScheduledTaskInterface> $tasks
     */
    public function __construct(
        #[AutowireIterator(ScheduledTaskInterface::class)]
        private readonly iterable $tasks,
        private readonly PendingMigrationRunner $migrationRunner,
        private readonly ManagerRegistry $doctrine,
        private readonly LockFactory $lockFactory,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct();
    }

    public function __invoke(): int
    {
        $this->migrationRunner->run();

        $status = Command::SUCCESS;
        foreach ($this->tasks as $task) {
            try {
                $this->runIfDue($task);
            } catch (Throwable $exception) {
                $this->logger->error('The scheduled task ' . $task::class . ' failed: ' . $exception->getMessage(), [
                    'exception' => $exception
                ]);
                $status = Command::FAILURE;
            }
        }

        return $status;
    }

    private function runIfDue(ScheduledTaskInterface $task): void
    {
        $lock = $this->lockFactory->createLock('scheduled-task-' . md5($task::class));
        if (!$lock->acquire(false)) {
            return;
        }

        try {
            $start = $this->clock->now();
            if ($this->isDue($task, $start)) {
                try {
                    $task->run();
                } finally {
                    $this->recordRun($task, $start);
                }
            }
        } finally {
            $lock->release();
        }
    }

    private function isDue(ScheduledTaskInterface $task, DateTimeImmutable $now): bool
    {
        $previousTime = new CronExpression($task->cronExpression())->getPreviousRunDate($now, 0, true);
        $scheduledTask = $this->doctrine->getManager()->find(ScheduledTask::class, $task::class);

        return $scheduledTask === null || $previousTime > $scheduledTask->getLastRunAt();
    }

    private function recordRun(ScheduledTaskInterface $task, DateTimeImmutable $start): void
    {
        // The task may have cleared the entity manager, and a database error closes it.
        $entityManager = $this->doctrine->resetManager();
        $scheduledTask = $entityManager->find(ScheduledTask::class, $task::class)
            ?? new ScheduledTask($task::class, $start);
        $scheduledTask->setLastRunAt($start);
        $entityManager->persist($scheduledTask);
        $entityManager->flush();
    }
}
