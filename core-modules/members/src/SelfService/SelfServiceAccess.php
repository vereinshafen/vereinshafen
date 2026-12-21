<?php

namespace Vereinshafen\Members\SelfService;

use Symfony\Bundle\SecurityBundle\Security;
use Vereinshafen\Core\Security\PrincipalInterface;
use Vereinshafen\Core\Settings\Settings;

/** Whether "Meine Daten" is on offer: the switch is on and a member (not the administrator) is logged in. */
final readonly class SelfServiceAccess
{
    public const string SWITCH = 'members.self_service';

    public function __construct(private Settings $settings, private Security $security)
    {
    }

    public function enabled(): bool
    {
        return $this->settings->get(self::SWITCH, false) === true;
    }

    /** The id of the logged-in member while the switch is on, else null. */
    public function memberId(): ?int
    {
        if (!$this->enabled()) {
            return null;
        }
        $user = $this->security->getUser();
        if (!$user instanceof PrincipalInterface || preg_match('/^member:(\d+)$/', $user->key(), $match) !== 1) {
            return null;
        }

        return (int) $match[1];
    }
}
