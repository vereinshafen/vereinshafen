<?php

namespace Vereinshafen\Fixture\Acting;

use DateTimeImmutable;
use Vereinshafen\Core\Background\ScheduledTaskInterface;

/** Due once: books in the first background run that finds an account. */
final readonly class BookTask implements ScheduledTaskInterface
{
    public const string PURPOSE = 'task';

    public function __construct(private Booker $booker)
    {
    }

    public function key(): string
    {
        return 'acting.book';
    }

    public function isDue(DateTimeImmutable $now, ?DateTimeImmutable $lastRun): bool
    {
        return $lastRun === null;
    }

    public function run(): void
    {
        $this->booker->book(self::PURPOSE);
    }
}
