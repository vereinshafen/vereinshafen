<?php

namespace Vereinshafen\Dashboard;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Layout\Api\MenuProviderInterface;
use Vereinshafen\Layout\Model\MenuItem;

#[AsTaggedItem(priority: 1000)]
final class DashboardMenu implements MenuProviderInterface
{
    public function menuItems(): array
    {
        return [new MenuItem(new TranslatableMessage('menu.dashboard'), 'dashboard', null)];
    }
}
