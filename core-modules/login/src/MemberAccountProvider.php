<?php

namespace Vereinshafen\Login;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;
use Vereinshafen\Core\Security\AccountProviderInterface;
use Vereinshafen\Members\Member\MemberDirectory;
use Vereinshafen\Members\Member\MemberNotFoundException;
use Vereinshafen\Members\Member\MemberView;

/** The accounts of members, asked after the administrator's. */
#[AsTaggedItem(priority: 50)]
final class MemberAccountProvider implements AccountProviderInterface, PasswordUpgraderInterface
{
    public function __construct(
        private readonly MemberDirectory $members,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoginAccess $access,
    ) {
    }

    public function loadByLogin(string $login): ?MemberPrincipal
    {
        $member = $this->members->byEmail($login);
        $principal = $member === null ? null : $this->principal($member);

        return $principal !== null && $principal->getPassword() !== null ? $principal : null;
    }

    public function loadByKey(string $key): ?MemberPrincipal
    {
        if (preg_match('/^member:(\d+)$/', $key, $match) !== 1) {
            return null;
        }
        try {
            return $this->principal($this->members->get((int) $match[1]));
        } catch (MemberNotFoundException) {
            return null;
        }
    }

    // @phpstan-ignore vereinshafen.unaskedWrite (rehashing the password is a step of the login)
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if ($user instanceof MemberPrincipal) {
            $this->entityManager->find(Account::class, $user->memberId())?->setPasswordHash($newHashedPassword);
            $this->entityManager->flush();
        }
    }

    private function principal(MemberView $member): ?MemberPrincipal
    {
        $account = $this->entityManager->find(Account::class, $member->id);
        if ($account === null) {
            return null;
        }
        $principal = new MemberPrincipal($member->id, trim($member->firstName . ' ' . $member->lastName), $account->getPasswordHash(), $member->email);

        return $this->access->mayLogIn($member) ? $principal : null;
    }
}
