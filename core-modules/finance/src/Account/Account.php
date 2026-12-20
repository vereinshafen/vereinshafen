<?php

namespace Vereinshafen\Finance\Account;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Vereinshafen\Core\Area\Area;

#[ORM\Entity]
#[ORM\Table(name: 'finance__account')]
#[ORM\UniqueConstraint(name: 'uniq_finance__account_name', columns: ['name'])]
#[ORM\Index(name: 'idx_finance__account_area', columns: ['area_id'])]
final class Account
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 100)]
        private string $name,
        #[ORM\Column(length: 20, enumType: AccountKind::class)]
        private AccountKind $kind,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'area_id', nullable: false)]
        private Area $area,
        #[ORM\Column(name: 'opening_balance_cents', type: 'bigint')]
        private int $openingBalanceCents,
        #[ORM\Column(name: 'opening_date', type: Types::DATE_IMMUTABLE)]
        private DateTimeImmutable $openingDate,
        #[ORM\Column(length: 100, nullable: true)]
        private ?string $identifier = null,
    ) {
    }

    public function update(string $name, AccountKind $kind, Area $area, int $openingBalanceCents, DateTimeImmutable $openingDate): void
    {
        $this->name = $name;
        $this->kind = $kind;
        $this->area = $area;
        $this->openingBalanceCents = $openingBalanceCents;
        $this->openingDate = $openingDate;
    }

    public function getIdentifier(): ?string
    {
        return $this->identifier;
    }

    public function setIdentifier(?string $identifier): void
    {
        $this->identifier = $identifier;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getKind(): AccountKind
    {
        return $this->kind;
    }

    public function getArea(): Area
    {
        return $this->area;
    }

    public function getOpeningBalanceCents(): int
    {
        return $this->openingBalanceCents;
    }

    public function getOpeningDate(): DateTimeImmutable
    {
        return $this->openingDate;
    }
}
