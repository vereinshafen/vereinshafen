<?php

namespace Vereinshafen\Core\Security;

/** Anyone who can log in; the administrator has the key 'admin'. */
interface Principal
{
    public function key(): string;

    public function displayName(): string;

    public function isAdministrator(): bool;
}
