<?php

namespace Vereinshafen\Fixture\Task;

use Vereinshafen\Schedule\Api\ScheduledTask;

final class NotingTask implements ScheduledTask
{
    public function cronExpression(): string
    {
        return '0 3 * * *';
    }

    public function run(): void
    {
        TaskFiles::noteRun('NotingTask');
    }
}
