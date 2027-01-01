<?php

namespace Vereinshafen\Module;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Layout\Api\MenuProviderInterface;
use Vereinshafen\Layout\Model\MenuItem;

#[AsTaggedItem(priority: 700)]
final class ModuleMenu implements MenuProviderInterface
{
    public function menuItems(): array
    {
        return [new MenuItem(new TranslatableMessage('menu.modules'), 'module_list', 'app.settings', 'settings')];
    }
}
