<?php

namespace Vereinshafen\Finance\Category;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'finance__category')]
#[ORM\UniqueConstraint(name: 'uniq_finance__category_name', columns: ['kind', 'name'])]
final class Category
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(name: 'archived_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $archivedAt = null;

    #[ORM\Column(name: 'no_receipts', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $noReceipts;

    public function __construct(
        #[ORM\Column(length: 100)]
        private string $name,
        #[ORM\Column(length: 20, enumType: CategoryKind::class)]
        private readonly CategoryKind $kind,
        #[ORM\Column(type: 'integer')]
        private int $position,
        #[ORM\Column(length: 20, nullable: true, enumType: TaxSphere::class)]
        private ?TaxSphere $sphere = null,
        bool $noReceipts = false,
    ) {
        $this->noReceipts = $noReceipts;
    }

    public function isNoReceipts(): bool
    {
        return $this->noReceipts;
    }

    public function setNoReceipts(bool $noReceipts): void
    {
        $this->noReceipts = $noReceipts;
    }

    public function update(string $name, int $position, ?TaxSphere $sphere, ?bool $noReceipts = null): void
    {
        $this->noReceipts = $noReceipts ?? $this->noReceipts;
        $this->name = $name;
        $this->position = $position;
        $this->sphere = $sphere;
    }

    public function archiveAt(?DateTimeImmutable $at): void
    {
        $this->archivedAt = $at;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getKind(): CategoryKind
    {
        return $this->kind;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getSphere(): ?TaxSphere
    {
        return $this->sphere;
    }

    public function isArchived(): bool
    {
        return $this->archivedAt !== null;
    }
}
