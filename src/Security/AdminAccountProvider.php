<?php

namespace Vereinshafen\Core\Security;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/** The administrator's account, key 'admin'; asked first. */
#[AsTaggedItem(priority: 100)]
final class AdminAccountProvider implements AccountProviderInterface, PasswordUpgraderInterface
{
    public function __construct(
        private readonly AdminRepository $admins,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function loadByLogin(string $login): ?Admin
    {
        $admin = $this->admins->loadUserByIdentifier($login);

        return $admin instanceof Admin ? $admin : null;
    }

    public function loadByKey(string $key): ?Admin
    {
        return $key === 'admin' ? $this->admins->find(1) : null;
    }

    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if ($user instanceof Admin) {
            $user->changePasswordHash($newHashedPassword);
            $this->entityManager->flush();
        }
    }
}
