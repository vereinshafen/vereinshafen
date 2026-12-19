<?php

namespace Vereinshafen\Core\Menu;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/** menu(): the visible entries in sections (club, then system), each by order. */
final class MenuTwigExtension extends AbstractExtension
{
    /** @param iterable<MenuContributorInterface> $contributors */
    public function __construct(
        #[AutowireIterator('vereinshafen.menu')]
        private readonly iterable $contributors,
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly RequestStack $requests,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('menu', $this->menu(...))];
    }

    /** @return list<array{section: string, items: list<array{item: MenuItem, icon: string, active: bool}>}> */
    public function menu(): array
    {
        $current = (string) $this->requests->getCurrentRequest()?->attributes->get('_route');
        $bySection = [MenuItem::CLUB => [], MenuItem::SYSTEM => []];
        foreach ($this->contributors as $contributor) {
            foreach ($contributor->items() as $item) {
                if ($item->right !== null && !$this->authorization->isGranted($item->right)) {
                    continue;
                }
                $bySection[$item->section][] = $item;
            }
        }

        $sections = [];
        foreach ($bySection as $section => $items) {
            if ($items === []) {
                continue;
            }
            usort($items, static fn(MenuItem $a, MenuItem $b): int => $a->order <=> $b->order);
            $sections[] = ['section' => (string) $section, 'items' => array_map(fn(MenuItem $item): array => [
                'item' => $item,
                'icon' => str_contains($item->icon, '@') ? $item->icon : '@Icons/' . $item->icon . '.svg',
                'active' => self::isActive($item->route, $current),
            ], $items)];
        }

        return $sections;
    }

    /** The route itself, or any route of its family: "x_index" is active on "x_form" as well. */
    private static function isActive(string $route, string $current): bool
    {
        if ($current === $route) {
            return true;
        }

        return str_ends_with($route, '_index') && str_starts_with($current, substr($route, 0, -5));
    }
}
