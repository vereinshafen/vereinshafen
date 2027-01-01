<?php

namespace Vereinshafen\Cron\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** When a scheduled task last ran: its class name and the start of that run. */
#[ORM\Entity]
class ScheduledTask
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
