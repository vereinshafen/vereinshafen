<?php

namespace Vereinshafen\Finance\Year;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** A calendar year that is closed for good. */
#[ORM\Entity]
#[ORM\Table(name: 'finance__closed_year')]
final class ClosedYear
{
    #[ORM\Column(name: 'closed_at', type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $closedAt;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'year', type: 'integer')]
        private int $year,
        #[ORM\Column(name: 'closed_by', length: 190)]
        private string $closedBy,
    ) {
        $this->closedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    public function getYear(): int
    {
        return $this->year;
    }

    public function getClosedAt(): DateTimeImmutable
    {
        return $this->closedAt;
    }

    /** The key of the principal. */
    public function getClosedBy(): string
    {
        return $this->closedBy;
    }
}
