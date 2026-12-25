<?php

namespace Vereinshafen\Fixture\Accounts;

use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Vereinshafen\Core\Security\PrincipalInterface;

/** The account the module answers for the administrator's e-mail address. */
final readonly class OutsideAccount implements PrincipalInterface, UserInterface, PasswordAuthenticatedUserInterface
{
    /** @param non-empty-string $key */
    public function __construct(private string $key, private string $passwordHash)
    {
    }

    public function key(): string
    {
        return $this->key;
    }

    public function displayName(): string
    {
        return 'Fremdkonto';
    }

    public function isAdministrator(): bool
    {
        return false;
    }

    /** @return non-empty-string */
    public function getUserIdentifier(): string
    {
        return $this->key;
    }

    public function getPassword(): string
    {
        return $this->passwordHash;
    }

    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }

    public function eraseCredentials(): void
    {
    }
}
