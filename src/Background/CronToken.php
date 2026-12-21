<?php

namespace Vereinshafen\Core\Background;

use Vereinshafen\Core\Settings\Settings;

/** The secret in the address of background work: created on first use, then stored and unchanged. */
final class CronToken
{
    private const string SETTING = 'core.cron_token';

    public function __construct(private readonly Settings $settings)
    {
    }

    public function get(): string
    {
        $token = $this->settings->get(self::SETTING);
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $this->settings->set(self::SETTING, $token, true);
        }

        return $token;
    }

    /** False while no token exists: a call with any token must not create one. */
    public function matches(string $given): bool
    {
        $token = $this->settings->get(self::SETTING);

        return is_string($token) && $token !== '' && hash_equals($token, $given);
    }
}
