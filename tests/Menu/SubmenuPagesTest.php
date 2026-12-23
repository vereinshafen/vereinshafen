<?php

namespace Vereinshafen\Core\Tests\Menu;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Vereinshafen\Core\Tests\Support\MembersTestCase;

/** The submenus of the core and the modules delivered with it, as the administrator sees them (UI-07). */
final class SubmenuPagesTest extends MembersTestCase
{
    protected static function modules(): array
    {
        return ['members', 'finance', 'mass_mail'];
    }

    /** @return iterable<string, array{string, string, list<string>}> route of the page, route of the menu entry, routes of the submenu */
    public static function submenuPages(): iterable
    {
        yield 'E-Mail > Vorlagen' => ['core_mail_template_index', 'core_mail_index', ['core_mail_template_index', 'core_mail_frame', 'core_mail_settings']];
        yield 'Mitglieder > Ränge' => ['members_rank_index', 'members_index', ['members_status_index', 'members_rank_index', 'members_field_index']];
        yield 'Finanzen > Kategorien' => ['finance_category_index', 'finance_index', ['finance_account_index', 'finance_import', 'finance_statement', 'finance_year_index', 'finance_category_index', 'finance_spheres']];
        yield 'Serienmail > Einstellungen' => ['mass_mail_settings', 'mass_mail_index', ['mass_mail_settings']];
    }

    /** @param list<string> $submenuRoutes */
    #[Test]
    #[DataProvider('submenuPages')]
    public function UI_07_ModulesShowTheirSubmenu(string $route, string $entryRoute, array $submenuRoutes): void
    {
        $path = self::path($route);
        $page = $this->client->request('GET', $path);
        self::assertResponseStatusCodeSame(200);

        $entry = $page->filter('#sidebar-menu li.nav-item.dropdown')->reduce(
            static fn(Crawler $item): bool => $item->filter(sprintf('a.nav-link[href="%s"]', self::path($entryRoute)))->count() > 0
        );
        self::assertCount(1, $entry, 'The menu entry of the module does not show as an entry with a submenu.');
        $items = $entry->filter('.dropdown-menu.show a.dropdown-item');
        self::assertEqualsCanonicalizing(
            array_map(self::path(...), $submenuRoutes),
            $items->each(static fn(Crawler $item): string => (string) $item->attr('href')),
            'The open submenu does not show the pages of the module.'
        );

        $current = $page->filter('#sidebar-menu [aria-current="page"]');
        self::assertCount(1, $current, 'Not exactly one menu link marks the current page.');
        self::assertSame($path, $current->attr('href'), 'The menu marks another page.');
        self::assertCount(1, $items->filter('[aria-current="page"]'), 'The current page is not marked in the submenu.');
    }

    /** @return iterable<string, array{string, list<string>, list<string>}> route of the page, routes of the other pages of the module, routes of its actions */
    public static function headerPages(): iterable
    {
        $finance = ['finance_index', 'finance_account_index', 'finance_import', 'finance_statement', 'finance_year_index', 'finance_category_index', 'finance_spheres'];
        yield 'bookings list' => ['finance_index', $finance, ['finance_booking_new', 'finance_area_transfer_new']];
        yield 'categories list' => ['finance_category_index', $finance, ['finance_category_new']];
        yield 'member list' => ['members_index', ['members_index', 'members_status_index', 'members_rank_index', 'members_field_index'], ['members_new']];
        yield 'mass mail list' => ['mass_mail_index', ['mass_mail_index', 'mass_mail_settings'], ['mass_mail_new']];
        yield 'mail list' => ['core_mail_index', ['core_mail_index', 'core_mail_template_index', 'core_mail_frame', 'core_mail_settings'], []];
    }

    /**
     * @param list<string> $modulePages
     * @param list<string> $actions
     */
    #[Test]
    #[DataProvider('headerPages')]
    public function UI_07_HeadersHoldOnlyActions(string $route, array $modulePages, array $actions): void
    {
        $page = $this->client->request('GET', self::path($route));
        self::assertResponseStatusCodeSame(200);

        $links = $page->filter('.page-header a[href]')->each(static fn(Crawler $link): string => (string) $link->attr('href'));
        $otherPages = array_map(self::path(...), array_diff($modulePages, [$route]));
        self::assertSame([], array_values(array_intersect($links, $otherPages)), 'The page header links to other pages of the module.');
        foreach ($actions as $action) {
            self::assertContains(self::path($action), $links, sprintf('The page header lost the action %s.', $action));
        }
    }

    private static function path(string $route): string
    {
        return self::service(UrlGeneratorInterface::class)->generate($route);
    }
}
