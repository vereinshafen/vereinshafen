<?php

namespace Vereinshafen\Core\Background;

use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/** Work that runs from time to time; the cron command asks every minute whether it is due. */
#[AutoconfigureTag('vereinshafen.scheduled_task')]
interface ScheduledTaskInterface
{
    /** Starts with the module id and a dot. */
    public function key(): string;

    /** Both times are UTC; $lastRun is null while the task never ended. */
    public function isDue(DateTimeImmutable $now, ?DateTimeImmutable $lastRun): bool;

    public function run(): void;
}
