<?php

namespace Vereinshafen\Finance\Account;

use Vereinshafen\Finance\FinanceModule;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Vereinshafen\Core\Role\RoleService;
use Vereinshafen\Core\Setup\SetupCompleted;

/** Leaves the role "Finanzprüfer" with the right to read the finances after the setup. */
final readonly class SetupRoleListener
{
    public function __construct(private RoleService $roles)
    {
    }

    #[AsEventListener]
    public function setupCompleted(SetupCompleted $event): void
    {
        $this->roles->createIfAbsent('Finanzprüfer', [FinanceModule::READ]);
    }
}
