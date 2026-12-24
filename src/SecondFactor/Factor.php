<?php

namespace Vereinshafen\Core\SecondFactor;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/** One second factor of an account (kind "totp" or "webauthn", a security key or passkey). Written with SQL by FactorCheck and SecondFactor. */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'core__second_factor')]
#[ORM\Index(name: 'idx_core__second_factor_principal', columns: ['principal'])]
final class Factor
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 100)]
        private string $principal,
        #[ORM\Column(length: 20)]
        private string $kind,
        #[ORM\Column(length: 100)]
        private string $label,
        #[ORM\Column(type: 'text')]
        private string $data,
        #[ORM\Column]
        private DateTimeImmutable $createdAt,
        #[ORM\Column(nullable: true)]
        private ?DateTimeImmutable $lastUsedAt = null,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPrincipal(): string
    {
        return $this->principal;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getData(): string
    {
        return $this->data;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastUsedAt(): ?DateTimeImmutable
    {
        return $this->lastUsedAt;
    }
}
