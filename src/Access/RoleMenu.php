<?php

namespace Vereinshafen\Access;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Layout\Api\MenuProviderInterface;
use Vereinshafen\Layout\Model\MenuItem;

#[AsTaggedItem(priority: 900)]
final class RoleMenu implements MenuProviderInterface
{
    public function menuItems(): array
    {
        return [new MenuItem(new TranslatableMessage('menu.roles'), 'roles', 'app.users', 'settings')];
    }
}
