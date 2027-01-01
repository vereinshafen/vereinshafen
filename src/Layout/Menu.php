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
     * The entries of the top level or, with a route, those that stand under its entry. There is one
     * level below the top: an entry whose parent is no entry of the top level stands there itself.
     *
     * @return list<MenuItem> the entries of the core first, then those of the modules
     */
    #[AsTwigFunction('menu_items')]
    public function items(?string $parent = null): array
    {
        $items = [];
        foreach ($this->providers as $provider) {
            array_push($items, ...$provider->menuItems());
        }
        $parents = [];
        foreach ($items as $item) {
            if ($item->parent === null) {
                $parents[] = $item->route;
            }
        }

        return array_values(array_filter(
            $items,
            static fn (MenuItem $item): bool => $parent === (
                in_array($item->parent, $parents, true) ? $item->parent : null
            )
        ));
    }
}
