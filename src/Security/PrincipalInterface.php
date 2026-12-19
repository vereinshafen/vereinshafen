<?php

namespace Vereinshafen\Core\Security;

/** Anyone who can log in; the administrator has the key 'admin'. */
interface PrincipalInterface
{
    public function key(): string;

    public function displayName(): string;

    public function isAdministrator(): bool;
}
