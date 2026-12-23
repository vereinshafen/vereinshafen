<?php

namespace Vereinshafen\Login;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Vereinshafen\Core\Role\RoleService;
use Vereinshafen\Core\Setup\SetupCompleted;

/** Leaves the role "Mitglied" with the right to log in after the setup. */
final readonly class SetupRoleListener
{
    public function __construct(private RoleService $roles)
    {
    }

    #[AsEventListener]
    public function setupCompleted(SetupCompleted $event): void
    {
        $this->roles->createIfAbsent('Mitglied', [LoginModule::LOGIN]);
    }
}
