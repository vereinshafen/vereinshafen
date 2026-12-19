<?php

namespace Vereinshafen\Core\Setup;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Settings\Settings;

/** Creates the administrator and the club name in one transaction. */
final class AdminSetup
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly Settings $settings,
    ) {
    }

    public function run(string $clubName, string $username, string $email, string $password): void
    {
        $hash = $this->hasher->hashPassword(new Admin($username, $email, ''), $password);
        $this->entityManager->wrapInTransaction(function () use ($clubName, $username, $email, $hash): void {
            $this->entityManager->persist(new Admin(trim($username), trim($email), $hash));
            $this->entityManager->flush();
            $this->settings->set('club.name', trim($clubName));
        });
    }
}
