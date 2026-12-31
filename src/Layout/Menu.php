<?php

namespace Vereinshafen\Layout;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Twig\Attribute\AsTwigFunction;
use Vereinshafen\Layout\Api\MenuProviderInterface;
use Vereinshafen\Layout\Model\MenuItem;

final class Menu
{
    /**
     * @param iterable<MenuProviderInterface> $providers
     */
    public function __construct(
        #[AutowireIterator(MenuProviderInterface::class)]
        private readonly iterable $providers
    ) {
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
