<?php

namespace Vereinshafen\Example\Member;

use DateTimeImmutable;
use Symfony\Component\Messenger\MessageBusInterface;
use Vereinshafen\Core\Background\ScheduledTaskInterface;

/** Once a day it asks for the remarks without a member to be removed. */
final readonly class RemarksTask implements ScheduledTaskInterface
{
    public function __construct(private MessageBusInterface $bus)
    {
    }

    public function key(): string
    {
        return 'example.remarks';
    }

    public function isDue(DateTimeImmutable $now, ?DateTimeImmutable $lastRun): bool
    {
        return $lastRun === null || $lastRun < $now->modify('-1 day');
    }

    public function run(): void
    {
        $this->bus->dispatch(new RemoveOldRemarks());
    }
}
