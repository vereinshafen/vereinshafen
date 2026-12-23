<?php

namespace Vereinshafen\Core\SecondFactor;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/** The hash of one recovery code of an account. Written with SQL by FactorCheck and SecondFactor. */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'core__recovery_code')]
#[ORM\Index(name: 'idx_core__recovery_code_principal', columns: ['principal', 'code_hash'])]
final class RecoveryCode
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 100)]
        private string $principal,
        #[ORM\Column(length: 64)]
        private string $codeHash,
        #[ORM\Column(nullable: true)]
        private ?DateTimeImmutable $usedAt = null,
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

    public function getCodeHash(): string
    {
        return $this->codeHash;
    }

    public function getUsedAt(): ?DateTimeImmutable
    {
        return $this->usedAt;
    }
}
