<?php

namespace Vereinshafen\Finance\Booking;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Intake\IncomingBooking;
use Vereinshafen\Finance\Intake\Intake;
use Vereinshafen\Finance\Receipt\Receipt;

#[ORM\Entity]
#[ORM\Table(name: 'finance__booking')]
#[ORM\UniqueConstraint(name: 'uniq_finance__booking_partner', columns: ['transfer_partner_id'])]
#[ORM\UniqueConstraint(name: 'uniq_finance__booking_external', columns: ['account_id', 'external_id'])]
#[ORM\Index(name: 'idx_finance__booking_account', columns: ['account_id'])]
#[ORM\Index(name: 'idx_finance__booking_intake', columns: ['intake_id'])]
final class Booking
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'transfer_partner_id', nullable: true)]
    private ?Booking $partner = null;

    #[ORM\Column(name: 'value_on', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $valueOn = null;

    #[ORM\Column(name: 'counterparty_account', length: 100, options: ['default' => ''])]
    private string $counterpartyAccount = '';

    #[ORM\Column(name: 'external_id', length: 100, nullable: true)]
    private ?string $externalId = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'intake_id', nullable: true)]
    private ?Intake $intake = null;

    #[ORM\Column(name: 'no_receipt', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $noReceipt = false;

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

    /** A regular booking of an import; the booking starts without parts, the intake adds them. */
    public static function imported(Account $account, IncomingBooking $incoming, Intake $intake): self
    {
        $booking = new self(BookingKind::Regular, $account, $incoming->bookedOn, $incoming->amountCents, mb_substr($incoming->counterparty, 0, 190), $incoming->purpose);
        $booking->valueOn = $incoming->valueOn;
        $booking->counterpartyAccount = mb_substr($incoming->counterpartyAccount, 0, 100);
        $booking->externalId = $incoming->externalId;
        $booking->intake = $intake;

        return $booking;
    }

    public function isNoReceipt(): bool
    {
        return $this->noReceipt;
    }

    public function setNoReceipt(bool $noReceipt): void
    {
        $this->noReceipt = $noReceipt;
    }

    public function getValueOn(): ?DateTimeImmutable
    {
        return $this->valueOn;
    }

    public function getCounterpartyAccount(): string
    {
        return $this->counterpartyAccount;
    }

    public function getExternalId(): ?string
    {
        return $this->externalId;
    }

    public function getIntake(): ?Intake
    {
        return $this->intake;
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
