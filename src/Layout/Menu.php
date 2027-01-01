<?php

namespace Vereinshafen\Layout;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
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
        private readonly iterable $providers,
        private readonly AuthorizationCheckerInterface $authorizationChecker
    ) {
    }

    /**
     * The entries of the top level or, with a route, those that stand under its entry. There is one
     * level below the top: an entry whose parent is no visible entry of the top level stands there itself.
     *
     * @return list<MenuItem> the entries in the order of their priorities, the largest first
     */
    #[AsTwigFunction('menu_items')]
    public function items(?string $parent = null): array
    {
        $items = [];
        foreach ($this->providers as $provider) {
            foreach ($provider->menuItems() as $item) {
                if ($this->authorizationChecker->isGranted($item->right ?? 'ROLE_USER')) {
                    $items[] = $item;
                }
            }
        }
        $parents = [];
        foreach ($items as $item) {
            if ($item->parent === null) {
                $parents[] = $item->route;
            }
        }

        $found = [];
        foreach ($items as $item) {
            $itemParent = in_array($item->parent, $parents, true) ? $item->parent : null;
            if ($itemParent === $parent) {
                $found[] = $item;
            }
        }

        return $found;
    }
}
