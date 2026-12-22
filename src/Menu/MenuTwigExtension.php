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

    /** @return list<array{section: string, items: list<array{item: MenuItem, icon: string, active: bool, open: bool, children: list<array{item: MenuItem, active: bool}>}>}> */
    public function menu(): array
    {
        $current = (string) $this->requests->getCurrentRequest()?->attributes->get('_route');
        $bySection = [MenuItem::CLUB => [], MenuItem::SYSTEM => []];
        foreach ($this->contributors as $contributor) {
            foreach ($contributor->items() as $item) {
                $children = array_values(array_filter($item->children, fn(MenuItem $child): bool => $this->granted($child)));
                if (!$this->granted($item) && $children === []) {
                    continue;
                }
                $bySection[$item->section][] = [$item, $children];
            }
        }

        $exact = false;
        foreach ($bySection as $entries) {
            foreach ($entries as [$item, $children]) {
                foreach ([$item, ...$children] as $candidate) {
                    $exact = $exact || self::matchesExactly($candidate, $current);
                }
            }
        }

        $sections = [];
        foreach ($bySection as $section => $entries) {
            if ($entries === []) {
                continue;
            }
            usort($entries, static fn(array $a, array $b): int => $a[0]->order <=> $b[0]->order);
            $sections[] = ['section' => (string) $section, 'items' => array_map(function (array $entry) use ($current, $exact): array {
                [$item, $children] = $entry;
                $marked = array_map(fn(MenuItem $child): array => ['item' => $child, 'active' => self::matches($child, $current, $exact)], $children);
                $childActive = in_array(true, array_column($marked, 'active'), true);
                $own = self::matches($item, $current, $exact);

                return [
                    'item' => $item,
                    'icon' => str_contains($item->icon, '@') ? $item->icon : '@Icons/' . $item->icon . '.svg',
                    'active' => $own && !$childActive,
                    'open' => $children !== [] && ($own || $childActive),
                    'children' => $marked,
                ];
            }, $entries)];
        }

        return $sections;
    }

    private function granted(MenuItem $item): bool
    {
        return $item->right === null || $this->authorization->isGranted($item->right);
    }

    /** An exact match anywhere in the menu wins over every route-family match. */
    private static function matches(MenuItem $item, string $current, bool $exact): bool
    {
        return $exact ? self::matchesExactly($item, $current) : self::isActive($item->route, $current) || in_array($current, $item->activeRoutes, true);
    }

    private static function matchesExactly(MenuItem $item, string $current): bool
    {
        return $item->route === $current || in_array($current, $item->activeRoutes, true);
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
