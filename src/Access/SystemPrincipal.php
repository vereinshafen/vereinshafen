<?php

namespace Vereinshafen\Core\Access;

use Vereinshafen\Core\Security\PrincipalInterface;

/** The system: every right, never a Symfony user, cannot log in. */
final readonly class SystemPrincipal implements PrincipalInterface
{
    public const string KEY = 'system';

    public function key(): string
    {
        return self::KEY;
    }

    public function displayName(): string
    {
        return 'System';
    }

    public function isAdministrator(): bool
    {
        return true;
    }
}
