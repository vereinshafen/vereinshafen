<?php

namespace Vereinshafen\Members\SelfService;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** A new e-mail address of a member that waits for its confirmation. */
#[ORM\Entity]
#[ORM\Table(name: 'members__email_change')]
#[ORM\UniqueConstraint(name: 'uniq_members__email_change_token', columns: ['token_hash'])]
final class EmailChange
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'member_id', type: 'integer')]
        private int $memberId,
        #[ORM\Column(name: 'new_email', length: 190)]
        private string $newEmail,
        #[ORM\Column(name: 'token_hash', length: 64)]
        private string $tokenHash,
        #[ORM\Column(name: 'expires_at', type: Types::DATETIME_IMMUTABLE)]
        private DateTimeImmutable $expiresAt,
    ) {
    }

    public function getMemberId(): int
    {
        return $this->memberId;
    }

    public function getNewEmail(): string
    {
        return $this->newEmail;
    }

    public function getTokenHash(): string
    {
        return $this->tokenHash;
    }

    public function getExpiresAt(): DateTimeImmutable
    {
        return $this->expiresAt;
    }
}
