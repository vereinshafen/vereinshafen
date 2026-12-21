<?php

namespace Vereinshafen\Login;

use Vereinshafen\Core\Access\AccessControl;
use Vereinshafen\Core\Settings\Settings;
use Vereinshafen\Members\Member\MemberView;

/** Whether a member may log in now: the switch is on, the member has not left and holds the login right. */
final readonly class LoginAccess
{
    public const string SWITCH = 'login.member_login';
    public const string RIGHT = LoginModule::LOGIN;

    public function __construct(private Settings $settings, private AccessControl $access)
    {
    }

    public function enabled(): bool
    {
        return $this->settings->get(self::SWITCH, false) === true;
    }

    /** The switch is on, the member has not left, has an e-mail address and holds the login right. */
    public function mayLogIn(MemberView $member): bool
    {
        return $this->enabled()
            && !$member->hasLeft
            && trim((string) $member->email) !== ''
            && $this->access->allows(new MemberPrincipal($member->id, '', null), self::RIGHT, null);
    }
}
