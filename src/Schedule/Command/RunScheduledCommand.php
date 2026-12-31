<?php

namespace Vereinshafen\Schedule\Command;

use Cron\CronExpression;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Lock\LockFactory;
use Throwable;
use Vereinshafen\Module\PendingMigrationRunner;
use Vereinshafen\Schedule\Api\ScheduledTask;
use Vereinshafen\Schedule\Entity\TaskRun;

#[AsCommand(name: 'app:run-scheduled', description: 'Runs the scheduled tasks that are due; started every minute')]
final class RunScheduledCommand extends Command
{
    /**
     * @param iterable<ScheduledTask> $tasks
     */
    public function __construct(
        #[AutowireIterator(ScheduledTask::class)]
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
            if (!$this->runIfDue($task)) {
                $status = Command::FAILURE;
            }
        }

        return $status;
    }

    /**
     * @return bool false when the task ended with an error
     */
    private function runIfDue(ScheduledTask $task): bool
    {
        $name = $task::class;
        $lock = $this->lockFactory->createLock('scheduled-task-' . md5($name));
        if (!$lock->acquire(false)) {
            return true;
        }

        try {
            $start = $this->clock->now();
            $lastRun = $this->doctrine->getManager()->find(TaskRun::class, $name);
            $previousTime = new CronExpression($task->cronExpression())->getPreviousRunDate($start, 0, true);
            if ($lastRun !== null && $previousTime <= $lastRun->getLastRunAt()) {
                return true;
            }

            $succeeded = true;
            try {
                $task->run();
            } catch (Throwable $exception) {
                $this->logger->error('The scheduled task ' . $name . ' failed: ' . $exception->getMessage(), [
                    'exception' => $exception
                ]);
                $succeeded = false;
                // A database error closes the entity manager; the run is recorded with a new one.
                $this->doctrine->resetManager();
                $lastRun = $this->doctrine->getManager()->find(TaskRun::class, $name);
            }

            $entityManager = $this->doctrine->getManager();
            if ($lastRun === null) {
                $entityManager->persist(new TaskRun($name, $start));
            } else {
                $lastRun->setLastRunAt($start);
            }
            $entityManager->flush();

            return $succeeded;
        } finally {
            $lock->release();
        }
    }
}
