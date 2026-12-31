<?php

namespace Vereinshafen\Module;

use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Layout\Api\MenuItem;
use Vereinshafen\Layout\Api\MenuProvider;

final class ModuleMenu implements MenuProvider
{
    public function menuItems(): array
    {
        return [new MenuItem(new TranslatableMessage('menu.modules'), 'module_list')];
    }
}
