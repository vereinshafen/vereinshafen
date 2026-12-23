<?php

namespace Vereinshafen\Core\Setup;

use Doctrine\ORM\EntityManagerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Vereinshafen\Core\Area\AreaService;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Settings\Settings;

/** Creates the administrator, the club name and the area "Verein" in one transaction. */
final class AdminSetup
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly Settings $settings,
        private readonly AreaService $areas,
        private readonly EventDispatcherInterface $events,
    ) {
    }

    /** The administrator password arrives hashed, because the first page keeps only the hash in the session. */
    public function run(string $clubName, string $email, string $passwordHash, ?FirstMember $firstMember = null): void
    {
        $this->entityManager->wrapInTransaction(function () use ($clubName, $email, $passwordHash, $firstMember): void {
            $this->entityManager->persist(new Admin($email, $passwordHash));
            $this->entityManager->flush();
            $this->settings->set('club.name', $clubName);
            $this->events->dispatch(new SetupCompleted((int) $this->areas->create('Verein')->getId(), $firstMember));
        });
    }

    public function hashAdminPassword(string $plainPassword): string
    {
        return $this->hasher->hashPassword(new Admin('', ''), $plainPassword);
    }

    /** Both kinds of account use the one hasher of PasswordAuthenticatedUserInterface. */
    public function hashMemberPassword(string $plainPassword): string
    {
        return $this->hashAdminPassword($plainPassword);
    }
}
