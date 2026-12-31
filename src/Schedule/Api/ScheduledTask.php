<?php

namespace Vereinshafen\Schedule\Api;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/** Work that app:run-scheduled runs in the background at the times of a cron expression. */
#[AutoconfigureTag]
interface ScheduledTask
{
    /** Such as "0 3 * * *" for every day at 3, in German time. */
    public function cronExpression(): string;

    public function run(): void;
}
