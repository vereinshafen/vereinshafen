<?php

namespace Vereinshafen\Core\Tests\Support;

use Symfony\Component\Security\Core\User\UserInterface;
use Vereinshafen\Core\Security\PrincipalInterface;

/** An account of the tests that is not the administrator, with the key it is given. */
final class TestPrincipal implements PrincipalInterface, UserInterface
{
    /** @param non-empty-string $key */
    public function __construct(private readonly string $key)
    {
    }

    public function key(): string
    {
        return $this->key;
    }

    public function displayName(): string
    {
        return $this->key;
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

    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }

    public function eraseCredentials(): void
    {
    }
}
