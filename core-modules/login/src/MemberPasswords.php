<?php

namespace Vereinshafen\Login;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

/** Stores the password of a member's account. */
final readonly class MemberPasswords
{
    public function __construct(private EntityManagerInterface $entityManager, private PasswordHasherFactoryInterface $hashers)
    {
    }

    /** Creates the account when it is missing. */
    public function set(int $memberId, string $plainPassword): void
    {
        $this->setHash($memberId, $this->hashers->getPasswordHasher(PasswordAuthenticatedUserInterface::class)->hash($plainPassword));
    }

    /** Stores a hash made already; creates the account when it is missing. */
    public function setHash(int $memberId, string $hash): void
    {
        $account = $this->entityManager->find(Account::class, $memberId);
        if ($account === null) {
            $account = new Account($memberId);
            $this->entityManager->persist($account);
        }
        $account->setPasswordHash($hash);
        $this->entityManager->flush();
    }
}
