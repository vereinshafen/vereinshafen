<?php

namespace Vereinshafen\MassMail;

use DateTimeImmutable;
use Vereinshafen\Core\Background\ScheduledTaskInterface;

/** Catches up what the events of the outbox missed. */
final readonly class MailingTask implements ScheduledTaskInterface
{
    public function __construct(private MailingTracker $tracker)
    {
    }

    public function key(): string
    {
        return 'mass_mail.align';
    }

    public function isDue(DateTimeImmutable $now, ?DateTimeImmutable $lastRun): bool
    {
        return true;
    }

    public function run(): void
    {
        $this->tracker->align();
    }
}
