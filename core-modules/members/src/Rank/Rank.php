<?php

namespace Vereinshafen\Members\Rank;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'members__rank')]
#[ORM\UniqueConstraint(name: 'uniq_members__rank_name', columns: ['name'])]
final class Rank
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 100)]
        private string $name,
        #[ORM\Column(name: 'fee_kind', length: 20, enumType: FeeKind::class)]
        private FeeKind $feeKind,
        #[ORM\Column(name: 'fee_interval', length: 20, enumType: FeeInterval::class)]
        private FeeInterval $feeInterval,
        #[ORM\Column(name: 'fee_cents', type: 'bigint')]
        private int $feeCents,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getFeeKind(): FeeKind
    {
        return $this->feeKind;
    }

    public function getFeeInterval(): FeeInterval
    {
        return $this->feeInterval;
    }

    public function getFeeCents(): int
    {
        return $this->feeCents;
    }

    public function update(string $name, FeeKind $feeKind, FeeInterval $feeInterval, int $feeCents): void
    {
        $this->name = $name;
        $this->feeKind = $feeKind;
        $this->feeInterval = $feeInterval;
        $this->feeCents = $feeCents;
    }
}
