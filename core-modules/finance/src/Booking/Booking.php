<?php

namespace Vereinshafen\Finance\Booking;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Receipt\Receipt;

#[ORM\Entity]
#[ORM\Table(name: 'finance__booking')]
#[ORM\UniqueConstraint(name: 'uniq_finance__booking_partner', columns: ['transfer_partner_id'])]
#[ORM\Index(name: 'idx_finance__booking_account', columns: ['account_id'])]
final class Booking
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'transfer_partner_id', nullable: true)]
    private ?Booking $partner = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    /** @var Collection<int, BookingPart> */
    #[ORM\OneToMany(targetEntity: BookingPart::class, mappedBy: 'booking', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $parts;

    /** @var Collection<int, Receipt> */
    #[ORM\OneToMany(targetEntity: Receipt::class, mappedBy: 'booking')]
    #[ORM\OrderBy(['id' => 'ASC'])]
    private Collection $receipts;

    /** $account is null only for an area transfer; the booking starts without parts. */
    public function __construct(
        #[ORM\Column(length: 20, enumType: BookingKind::class)]
        private BookingKind $kind,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'account_id', nullable: true)]
        private ?Account $account,
        #[ORM\Column(name: 'booked_on', type: Types::DATE_IMMUTABLE)]
        private DateTimeImmutable $bookedOn,
        #[ORM\Column(name: 'amount_cents', type: 'bigint')]
        private int $amountCents,
        #[ORM\Column(length: 190)]
        private string $counterparty,
        #[ORM\Column(type: Types::TEXT)]
        private string $purpose,
    ) {
        $this->createdAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $this->parts = new ArrayCollection();
        $this->receipts = new ArrayCollection();
    }

    /** @return list<Receipt> in the order of their ids */
    public function getReceipts(): array
    {
        return array_values($this->receipts->toArray());
    }

    /**
     * Replaces all parts; the caller has checked the sum.
     *
     * @param non-empty-list<BookingPart> $parts
     */
    public function replaceParts(array $parts): void
    {
        $this->parts->clear();
        foreach ($parts as $part) {
            $this->parts->add($part);
        }
    }

    public function update(?Account $account, DateTimeImmutable $bookedOn, int $amountCents, string $counterparty, string $purpose): void
    {
        $this->account = $account;
        $this->bookedOn = $bookedOn;
        $this->amountCents = $amountCents;
        $this->counterparty = $counterparty;
        $this->purpose = $purpose;
    }

    public function setKind(BookingKind $kind): void
    {
        $this->kind = $kind;
    }

    /** Sets this side only; the service sets the other. */
    public function setPartner(?Booking $partner): void
    {
        $this->partner = $partner;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getKind(): BookingKind
    {
        return $this->kind;
    }

    public function getAccount(): ?Account
    {
        return $this->account;
    }

    public function getBookedOn(): DateTimeImmutable
    {
        return $this->bookedOn;
    }

    public function getAmountCents(): int
    {
        return $this->amountCents;
    }

    public function getCounterparty(): string
    {
        return $this->counterparty;
    }

    public function getPurpose(): string
    {
        return $this->purpose;
    }

    public function getPartner(): ?Booking
    {
        return $this->partner;
    }

    /** @return list<BookingPart> in the order of their ids */
    public function getParts(): array
    {
        return array_values($this->parts->toArray());
    }
}
