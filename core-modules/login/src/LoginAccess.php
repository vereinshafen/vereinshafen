<?php

namespace Vereinshafen\Login;

use Doctrine\ORM\EntityManagerInterface;
use Vereinshafen\Core\Access\AccessControl;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Settings\Settings;
use Vereinshafen\Members\Member\MemberView;

/** Whether a member may log in now: the switch is on, the member has not left and holds the login right. */
final readonly class LoginAccess
{
    public const string SWITCH = 'login.member_login';
    public const string RIGHT = LoginModule::LOGIN;

    public function __construct(private Settings $settings, private AccessControl $access, private EntityManagerInterface $entityManager)
    {
    }

    public function enabled(): bool
    {
        return $this->settings->get(self::SWITCH, false) === true;
    }

    /** The switch is on, the member has not left, has an e-mail address other than the administrator's and holds the login right. */
    public function mayLogIn(MemberView $member): bool
    {
        return $this->enabled()
            && !$member->hasLeft
            && trim((string) $member->email) !== ''
            && !$this->isAdministrators(trim((string) $member->email))
            && $this->access->allows(new MemberPrincipal($member->id, '', null), self::RIGHT, null);
    }

    /** The login goes to the administrator when the address equals the user name or e-mail of the administrator. */
    private function isAdministrators(string $address): bool
    {
        $admin = $this->entityManager->getRepository(Admin::class)->findOneBy([]);
        if ($admin === null) {
            return false;
        }
        $address = mb_strtolower($address);

        return mb_strtolower(trim($admin->getEmail())) === $address || mb_strtolower(trim($admin->getUsername())) === $address;
    }
}
