<?php

namespace Vereinshafen\Core\Background;

use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Access\Actor;
use Vereinshafen\Core\Settings\SecretUnreadableException;
use Vereinshafen\Core\Settings\Settings;

/** The secret in the address of background work: created on first use, then stored and unchanged. */
final class CronToken
{
    private const string SETTING = 'core.cron_token';

    public function __construct(private readonly Settings $settings, private readonly Actor $actor)
    {
    }

    /** @throws AccessDeniedException unless the administrator or the system acts */
    public function get(): string
    {
        if ($this->actor->principal()?->isAdministrator() !== true) {
            throw new AccessDeniedException('Only the administrator or the system may read the secret of the background address.');
        }
        $token = $this->stored();
        if ($token === null) {
            $token = bin2hex(random_bytes(32));
            $this->settings->set(self::SETTING, $token, true);
        }

        return $token;
    }

    /** False while no token exists: a call with any token must not create one. */
    public function matches(string $given): bool
    {
        $token = $this->stored();

        return $token !== null && hash_equals($token, $given);
    }

    /** An unreadable token (the APP_SECRET changed, for example after a restore) counts as missing. */
    private function stored(): ?string
    {
        try {
            $token = $this->settings->get(self::SETTING);
        } catch (SecretUnreadableException) {
            return null;
        }

        return is_string($token) && $token !== '' ? $token : null;
    }
}
