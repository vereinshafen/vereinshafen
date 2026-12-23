<?php

namespace Vereinshafen\Core\Setup;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Vereinshafen\Core\Access\Right;
use Vereinshafen\Core\Access\RightRegistry;
use Vereinshafen\Core\Role\RoleService;

/** Leaves the role "Vorstand" with every registered right after the setup. */
final readonly class SetupRolesListener
{
    public function __construct(
        private RoleService $roles,
        private RightRegistry $registry,
    ) {
    }

    #[AsEventListener]
    public function setupCompleted(SetupCompleted $event): void
    {
        $keys = array_map(static fn(Right $right): string => $right->key, $this->registry->all());
        $this->roles->createIfAbsent('Vorstand', array_values($keys), true);
    }
}
