<?php

namespace Vereinshafen\Fixture\Task;

use Vereinshafen\Cron\Api\ScheduledTaskInterface;

final class WaitingTask implements ScheduledTaskInterface
{
    public function cronExpression(): string
    {
        return '0 3 * * *';
    }

    /**
     * Waits while the file "hold" exists, at most 30 seconds, so that a test
     * can end the process while the task runs.
     */
    public function run(): void
    {
        TaskFiles::noteRun('WaitingTask');
        $deadline = microtime(true) + 30;
        while (is_file(TaskFiles::folder() . '/hold') && microtime(true) < $deadline) {
            usleep(20_000);
        }
    }
}
