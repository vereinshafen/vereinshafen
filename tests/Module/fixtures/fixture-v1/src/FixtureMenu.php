<?php

namespace Vereinshafen\Fixture;

use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Layout\Api\MenuProviderInterface;
use Vereinshafen\Layout\Model\MenuItem;

final class FixtureMenu implements MenuProviderInterface
{
    public function menuItems(): array
    {
        return [
            new MenuItem(
                label: new TranslatableMessage('menu.page', domain: 'fixture'),
                route: 'fixture_page',
                right: null
            ),
            new MenuItem(
                label: new TranslatableMessage('menu.settings', domain: 'fixture'),
                route: 'fixture_settings',
                right: null,
                parent: 'settings'
            )
        ];
    }
}
