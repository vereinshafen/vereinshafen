<?php

namespace Vereinshafen\Priority;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Layout\Api\MenuProviderInterface;
use Vereinshafen\Layout\Model\MenuItem;

#[AsTaggedItem(priority: 500)]
final class PriorityMenu implements MenuProviderInterface
{
    public function menuItems(): array
    {
        return [
            new MenuItem(
                label: new TranslatableMessage('menu.page', domain: 'priority'),
                route: 'priority_page',
                right: null
            )
        ];
    }
}
