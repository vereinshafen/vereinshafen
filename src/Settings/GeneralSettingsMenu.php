<?php

namespace Vereinshafen\Settings;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Layout\Api\MenuProviderInterface;
use Vereinshafen\Layout\Model\MenuItem;

#[AsTaggedItem(priority: 1000)]
final class GeneralSettingsMenu implements MenuProviderInterface
{
    public function menuItems(): array
    {
        return [new MenuItem(new TranslatableMessage('menu.settings_general'), 'settings', 'app.settings', 'settings')];
    }
}
