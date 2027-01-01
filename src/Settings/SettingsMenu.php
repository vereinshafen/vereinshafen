<?php

namespace Vereinshafen\Settings;

use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Layout\Api\MenuProviderInterface;
use Vereinshafen\Layout\Model\MenuItem;

final class SettingsMenu implements MenuProviderInterface
{
    public function menuItems(): array
    {
        return [new MenuItem(new TranslatableMessage('menu.settings'), 'settings', 'app.settings')];
    }
}
