<?php

namespace Vereinshafen\Fixture\Task;

use RuntimeException;
use Vereinshafen\Schedule\Api\ScheduledTask;

final class FailingTask implements ScheduledTask
{
    public function cronExpression(): string
    {
        return '0 3 * * *';
    }

    public function run(): void
    {
        TaskFiles::noteRun('FailingTask');
        if (is_file(TaskFiles::folder() . '/fail')) {
            throw new RuntimeException('The fixture task failed on purpose.');
        }
    }
}
