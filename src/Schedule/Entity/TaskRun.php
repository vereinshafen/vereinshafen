<?php

namespace Vereinshafen\Schedule\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** The start of the last run of a scheduled task. */
#[ORM\Entity]
#[ORM\Table(name: 'scheduled_task')]
class TaskRun
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 255)]
        private string $name,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private DateTimeImmutable $lastRunAt
    ) {
    }

    public function getLastRunAt(): DateTimeImmutable
    {
        return $this->lastRunAt;
    }

    public function setLastRunAt(DateTimeImmutable $lastRunAt): void
    {
        $this->lastRunAt = $lastRunAt;
    }
}
