<?php

namespace Vereinshafen\Fixture\Task;

use RuntimeException;
use Vereinshafen\Cron\Api\ScheduledTaskInterface;

final class FailingTask implements ScheduledTaskInterface
{
    public function cronExpression(): string
    {
        return is_file(TaskFiles::folder() . '/invalid') ? 'every morning' : '0 3 * * *';
    }

    public function run(): void
    {
        TaskFiles::noteRun('FailingTask');
        if (is_file(TaskFiles::folder() . '/fail')) {
            throw new RuntimeException('The fixture task failed on purpose.');
        }
    }
}
