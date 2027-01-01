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
     * The entries of the top level or, with the name of a submenu, those that stand under it. There is one
     * level below the top: a page whose parent is no submenu stands at the top level. An entry with a
     * submenu is only there when an entry stands under it.
     *
     * @return list<MenuItem> the entries in the order of their priorities, the largest first
     */
    #[AsTwigFunction('menu_items')]
    public function items(?string $parent = null): array
    {
        $items = [];
        foreach ($this->providers as $provider) {
            foreach ($provider->menuItems() as $item) {
                if ($item->submenu !== null || $this->authorizationChecker->isGranted($item->right ?? 'ROLE_USER')) {
                    $items[] = $item;
                }
            }
        }
        $submenus = [];
        foreach ($items as $item) {
            if ($item->submenu !== null) {
                $submenus[] = $item->submenu;
            }
        }

        $found = [];
        foreach ($items as $item) {
            $itemParent = in_array($item->parent, $submenus, true) ? $item->parent : null;
            if ($itemParent === $parent && ($item->submenu === null || $this->hasEntryUnder($items, $item->submenu))) {
                $found[] = $item;
            }
        }

        return $found;
    }

    /**
     * @param list<MenuItem> $items
     */
    private function hasEntryUnder(array $items, string $submenu): bool
    {
        foreach ($items as $item) {
            if ($item->parent === $submenu && $item->submenu === null) {
                return true;
            }
        }

        return false;
    }
}
