<?php

namespace Vereinshafen\Layout;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Twig\Attribute\AsTwigFunction;
use Vereinshafen\Layout\Api\MenuItem;
use Vereinshafen\Layout\Api\MenuProvider;

final class Menu
{
    /**
     * @param iterable<MenuProvider> $providers
     */
    public function __construct(#[AutowireIterator(MenuProvider::class)] private readonly iterable $providers)
    {
    }

    /**
     * @return list<MenuItem> the entries of the core first, then those of the modules
     */
    #[AsTwigFunction('menu_items')]
    public function items(): array
    {
        $items = [];
        foreach ($this->providers as $provider) {
            array_push($items, ...$provider->menuItems());
        }

        return $items;
    }
}
