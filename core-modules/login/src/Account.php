<?php

namespace Vereinshafen\Login;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Clock\Clock;

/** The login account of a member; it has no password until the member sets one. */
#[ORM\Entity]
#[ORM\Table(name: 'login__account')]
final class Account
{
    #[ORM\Column(name: 'password_hash', length: 255, nullable: true)]
    private ?string $passwordHash = null;

    #[ORM\Column(name: 'password_set_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $passwordSetAt = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'member_id', type: Types::INTEGER)]
        private int $memberId,
    ) {
        $this->createdAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    public function getMemberId(): int
    {
        return $this->memberId;
    }

    public function getPasswordHash(): ?string
    {
        return $this->passwordHash;
    }

    public function getPasswordSetAt(): ?DateTimeImmutable
    {
        return $this->passwordSetAt;
    }

    public function setPasswordHash(string $hash): void
    {
        $this->passwordHash = $hash;
        $this->passwordSetAt = DateTimeImmutable::createFromInterface(Clock::get()->now())->setTimezone(new DateTimeZone('UTC'));
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
