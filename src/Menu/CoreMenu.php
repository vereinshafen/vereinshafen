<?php

namespace Vereinshafen\Core\Menu;

/** The entries of the core. */
final class CoreMenu implements MenuContributorInterface
{
    public function items(): iterable
    {
        yield new MenuItem('layout.menu.dashboard', 'core', 'core_dashboard', 'home', MenuItem::CLUB, 0);
        yield new MenuItem('layout.menu.areas', 'core', 'core_area_index', 'inbox', MenuItem::SYSTEM, 10, 'ROLE_ADMIN');
        yield new MenuItem('layout.menu.roles', 'core', 'core_role_index', 'user-circle', MenuItem::SYSTEM, 20, 'ROLE_ADMIN');
        yield new MenuItem('layout.menu.modules', 'core', 'core_module_index', 'puzzle', MenuItem::SYSTEM, 30, 'ROLE_ADMIN');
        yield new MenuItem('layout.menu.mail', 'core', 'core_mail_index', 'mail', MenuItem::SYSTEM, 40, 'ROLE_ADMIN');
    }
}
