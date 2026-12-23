<?php

namespace Vereinshafen\Login;

use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Vereinshafen\Core\Security\MailRecipientInterface;
use Vereinshafen\Core\Security\PrincipalInterface;

/** A member who is logged in or logs in; the key is `member:<id>`. */
final class MemberPrincipal implements UserInterface, PasswordAuthenticatedUserInterface, PrincipalInterface, MailRecipientInterface
{
    public function __construct(
        private readonly int $memberId,
        private readonly string $name,
        private readonly ?string $passwordHash,
        private readonly ?string $email = null,
    ) {
    }

    public function memberId(): int
    {
        return $this->memberId;
    }

    /** @return non-empty-string */
    public function getUserIdentifier(): string
    {
        return 'member:' . $this->memberId;
    }

    public function getPassword(): ?string
    {
        return $this->passwordHash;
    }

    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }

    public function mailAddress(): ?string
    {
        return $this->email;
    }

    public function key(): string
    {
        return 'member:' . $this->memberId;
    }

    public function displayName(): string
    {
        return $this->name;
    }

    public function isAdministrator(): bool
    {
        return false;
    }

    public function eraseCredentials(): void
    {
    }
}
