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

    public function run(string $clubName, string $email, string $password): void
    {
        $hash = $this->hasher->hashPassword(new Admin($email, ''), $password);
        $this->entityManager->wrapInTransaction(function () use ($clubName, $email, $hash): void {
            $this->entityManager->persist(new Admin($email, $hash));
            $this->entityManager->flush();
            $this->settings->set('club.name', $clubName);
            $this->events->dispatch(new SetupCompleted((int) $this->areas->create('Verein')->getId()));
        });
    }
}
