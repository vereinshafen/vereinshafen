<?php

namespace Vereinshafen\Fixture;

use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Layout\Api\MenuItem;
use Vereinshafen\Layout\Api\MenuProvider;

final class FixtureMenu implements MenuProvider
{
    public function menuItems(): array
    {
        return [
            new MenuItem(
                label: new TranslatableMessage('menu.page', domain: 'fixture'),
                route: 'fixture_page'
            )
        ];
    }
}
