<?php

namespace Vereinshafen\Login;

use Vereinshafen\Core\Access\AccessControl;
use Vereinshafen\Core\Security\PrincipalInterface;
use Vereinshafen\Core\Settings\Settings;
use Vereinshafen\Members\Member\MemberView;

/** Whether a member may log in now: the switch is on, the member has not left and holds the login right. */
final readonly class LoginAccess
{
    public const string SWITCH = 'login.member_login';

    public function __construct(private Settings $settings, private AccessControl $access)
    {
    }

    public function enabled(): bool
    {
        return $this->settings->get(self::SWITCH, false) === true;
    }

    public function mayLogIn(MemberView $member, PrincipalInterface $principal): bool
    {
        return $this->enabled() && !$member->hasLeft && $this->access->allows($principal, LoginModule::LOGIN, null);
    }
}
