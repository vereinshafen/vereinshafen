<?php

namespace Vereinshafen\Core\Security;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/** The administrator's account, key 'admin'; asked first. */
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

    // @phpstan-ignore vereinshafen.unaskedWrite (rehashing the password at login; the update page logs in without a session)
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if ($user instanceof Admin) {
            $user->changePasswordHash($newHashedPassword);
            $this->entityManager->flush();
        }
    }
}
