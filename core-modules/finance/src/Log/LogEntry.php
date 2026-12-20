<?php

namespace Vereinshafen\Finance\Log;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Vereinshafen\Finance\Booking\Booking;

/** One change of a booking. */
#[ORM\Entity]
#[ORM\Table(name: 'finance__booking_log')]
#[ORM\Index(name: 'idx_finance__booking_log_booking', columns: ['booking_id'])]
final class LogEntry
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $at;

    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    public function __construct(
        #[ORM\ManyToOne(targetEntity: Booking::class)]
        #[ORM\JoinColumn(name: 'booking_id', nullable: false)]
        private Booking $booking,
        #[ORM\Column(name: 'principal_key', length: 190)]
        private string $principalKey,
        #[ORM\Column(length: 30, enumType: LogAction::class)]
        private LogAction $action,
        #[ORM\Column(name: '`before`', type: Types::JSON, nullable: true)]
        private ?array $before,
        #[ORM\Column(type: Types::JSON, nullable: true)]
        private ?array $after,
    ) {
        $this->at = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBooking(): Booking
    {
        return $this->booking;
    }

    public function getAt(): DateTimeImmutable
    {
        return $this->at;
    }

    public function getPrincipalKey(): string
    {
        return $this->principalKey;
    }

    public function getAction(): LogAction
    {
        return $this->action;
    }

    /** @return array<string, mixed>|null */
    public function getBefore(): ?array
    {
        return $this->before;
    }

    /** @return array<string, mixed>|null */
    public function getAfter(): ?array
    {
        return $this->after;
    }
}
