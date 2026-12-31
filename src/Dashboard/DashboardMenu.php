<?php

namespace Vereinshafen\Dashboard;

use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Layout\Api\MenuItem;
use Vereinshafen\Layout\Api\MenuProvider;

final class DashboardMenu implements MenuProvider
{
    public function menuItems(): array
    {
        return [new MenuItem(new TranslatableMessage('menu.dashboard'), 'dashboard')];
    }
}
