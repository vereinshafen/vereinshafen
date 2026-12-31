<?php

namespace Vereinshafen\Fixture\Task;

/**
 * The folder in which the tasks of the fixture module note their runs and
 * find what CronCommandTest asks of them: the file "fail" makes
 * FailingTask throw, "invalid" gives it an invalid cron expression, "hold" keeps
 * WaitingTask waiting.
 */
final class TaskFiles
{
    public static function folder(): string
    {
        return sys_get_temp_dir() . '/vereinshafen-scheduled-tasks';
    }

    public static function noteRun(string $task): void
    {
        file_put_contents(self::folder() . '/' . $task . '.runs', "run\n", FILE_APPEND);
    }
}
