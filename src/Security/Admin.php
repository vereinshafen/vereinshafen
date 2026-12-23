<?php

namespace Vereinshafen\Core\Security;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/** The one administrator of the installation; its row always has id 1. */
#[ORM\Entity(repositoryClass: AdminRepository::class)]
#[ORM\Table(name: 'core__admin')]
final class Admin implements UserInterface, PasswordAuthenticatedUserInterface, PrincipalInterface, MailRecipientInterface
{
    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    private int $id = 1;

    public function __construct(
        #[ORM\Column(length: 255)]
        private string $email,
        #[ORM\Column(name: 'password_hash', length: 255)]
        private string $passwordHash,
    ) {
    }

    /** @return non-empty-string */
    public function getUserIdentifier(): string
    {
        return 'admin';
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getPassword(): string
    {
        return $this->passwordHash;
    }

    public function getRoles(): array
    {
        return ['ROLE_ADMIN'];
    }

    public function mailAddress(): string
    {
        return $this->email;
    }

    public function key(): string
    {
        return 'admin';
    }

    public function displayName(): string
    {
        return $this->email;
    }

    public function isAdministrator(): bool
    {
        return true;
    }

    public function changePasswordHash(string $hash): void
    {
        $this->passwordHash = $hash;
    }

    public function eraseCredentials(): void
    {
    }
}
