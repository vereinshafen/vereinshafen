<?php

namespace Vereinshafen\Core\Background;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Throwable;
use Vereinshafen\Core\Access\Actor;

/** Runs the due tasks in the order of their keys. */
final readonly class ScheduledTasks
{
    /** @param iterable<ScheduledTaskInterface> $tasks */
    public function __construct(
        #[AutowireIterator('vereinshafen.scheduled_task')]
        private iterable $tasks,
        private Connection $connection,
        private ManagerRegistry $registry,
        private LoggerInterface $logger,
        private Actor $actor,
    ) {
    }

    /** @throws \Symfony\Component\Security\Core\Exception\AccessDeniedException unless the system acts */
    public function runDue(): void
    {
        $this->actor->requireSystem();
        $tasks = [];
        foreach ($this->tasks as $task) {
            $tasks[$task->key()] = $task;
        }
        ksort($tasks);

        $utc = new DateTimeZone('UTC');
        foreach ($tasks as $key => $task) {
            $now = new DateTimeImmutable('now', $utc);
            $lastRun = $this->lastRun($key);
            try {
                if (!$task->isDue($now, $lastRun)) {
                    continue;
                }
                $task->run();
            } catch (Throwable $exception) {
                $this->logger->error('The scheduled task {key} failed: {message}', ['key' => $key, 'message' => $exception->getMessage(), 'exception' => $exception]);
                $this->reopenManagers();
            }
            // Recorded after it ended, also when it failed; a killed run is not recorded and starts again.
            $this->record($key, new DateTimeImmutable('now', $utc), $lastRun !== null);
        }
    }

    private function lastRun(string $key): ?DateTimeImmutable
    {
        // @phpstan-ignore vereinshafen.queryText (the column name `key` is a reserved word of the schema and goes through quoteSingleIdentifier())
        $value = $this->connection->fetchOne('SELECT last_run_at FROM core__task_run WHERE ' . $this->connection->quoteSingleIdentifier('key') . ' = ?', [$key]);

        return $value === false ? null : new DateTimeImmutable((string) $value, new DateTimeZone('UTC'));
    }

    private function record(string $key, DateTimeImmutable $time, bool $known): void
    {
        $column = $this->connection->quoteSingleIdentifier('key');
        $value = $time->format('Y-m-d H:i:s');
        if ($known) {
            // @phpstan-ignore vereinshafen.queryText (the criteria key is the column `key`, quoted with quoteSingleIdentifier())
            $this->connection->update('core__task_run', ['last_run_at' => $value], [$column => $key]);
        } else {
            // @phpstan-ignore vereinshafen.queryText (the data key is the column `key`, quoted with quoteSingleIdentifier())
            $this->connection->insert('core__task_run', [$column => $key, 'last_run_at' => $value]);
        }
    }

    /** A task that failed in a flush leaves its entity manager closed. */
    private function reopenManagers(): void
    {
        foreach ($this->registry->getManagers() as $name => $manager) {
            if (method_exists($manager, 'isOpen') && !$manager->isOpen()) {
                $this->registry->resetManager($name);
            }
        }
    }
}
