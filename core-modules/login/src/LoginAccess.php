<?php

namespace Vereinshafen\Login;

use Doctrine\ORM\EntityManagerInterface;
use Vereinshafen\Core\Access\AccessControl;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Members\Member\MemberView;

/** Whether a member may log in now: the member has not left and holds the login right. */
final readonly class LoginAccess
{
    public const string RIGHT = LoginModule::LOGIN;

    public function __construct(private AccessControl $access, private EntityManagerInterface $entityManager)
    {
    }

    /** The member has not left, has an e-mail address other than the administrator's and holds the login right. */
    public function mayLogIn(MemberView $member): bool
    {
        return !$member->hasLeft
            && trim((string) $member->email) !== ''
            && !$this->isAdministrators(trim((string) $member->email))
            && $this->access->allows(new MemberPrincipal($member->id, '', null), self::RIGHT, null);
    }

    /** The login goes to the administrator when the address equals the e-mail address of the administrator. */
    private function isAdministrators(string $address): bool
    {
        $admin = $this->entityManager->getRepository(Admin::class)->findOneBy([]);
        if ($admin === null) {
            return false;
        }
        $address = mb_strtolower($address);

        return mb_strtolower(trim($admin->getEmail())) === $address;
    }
}
