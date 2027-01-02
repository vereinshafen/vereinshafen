<?php

namespace Vereinshafen\Ablage;

use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Layout\Api\MenuProviderInterface;
use Vereinshafen\Layout\Model\MenuItem;

final class PlacesMenu implements MenuProviderInterface
{
    public function menuItems(): array
    {
        return [
            new MenuItem(
                label: new TranslatableMessage('menu.places', domain: 'places'),
                route: 'places',
                right: 'places.view'
            )
        ];
    }
}
