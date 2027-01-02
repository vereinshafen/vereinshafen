<?php

namespace Vereinshafen\Tests\Layout;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Layout\Api\MenuProviderInterface;
use Vereinshafen\Layout\Menu;
use Vereinshafen\Layout\Model\MenuItem;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;

final class MenuTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    public function testMOD_09_ModuleBringsMenuEntries(): void
    {
        self::copyModule('fixture-v1');
        $client = self::administratorClient();

        $core = self::menu($client->request('GET', '/'));
        self::enableModules('fixture');
        $withModule = self::menu($client->request('GET', '/'));

        self::assertSame(
            [
                '/' => [],
                '/users' => [],
                'Einstellungen' => ['/settings', '/settings/roles', '/settings/areas', '/settings/modules']
            ],
            $core
        );
        $settings = ['/settings', '/settings/roles', '/settings/areas', '/settings/modules', '/settings/fixture'];
        self::assertSame(['/' => [], '/fixture' => [], '/users' => [], 'Einstellungen' => $settings], $withModule);
    }

    public function testUI_26_MenuByPriority(): void
    {
        self::copyModule('fixture-v1');
        self::copyModule('priority', 'priority');
        self::enableModules('fixture', 'priority');

        $menu = self::menu(self::administratorClient()->request('GET', '/'));

        self::assertSame(['/', '/priority', '/fixture', '/users', 'Einstellungen'], array_keys($menu));
    }

    public function testUI_23_SettingsSubmenu(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');

        $links = self::administratorClient()->request('GET', '/')->filter('aside #menu-settings a');

        $entries = array_map(
            static fn (array $link): array => [trim($link[0]), $link[1]],
            $links->extract(['_text', 'href'])
        );
        self::assertSame(
            [
                ['Allgemein', '/settings'],
                ['Rollen', '/settings/roles'],
                ['Bereiche', '/settings/areas'],
                ['Module', '/settings/modules'],
                ['Testeinstellungen', '/settings/fixture']
            ],
            $entries
        );
    }

    /**
     * Each case: a closure that prepares the page and gives its address, the link of the entry highlighted, the open
     * submenus and the bold submenu buttons.
     *
     * @return array<string, array{Closure(): string, string, list<string>, list<string>}>
     */
    public static function pages(): array
    {
        return [
            'Dashboard' => [static fn (): string => '/', '/', [], []],
            'Allgemein' => [static fn (): string => '/settings', '/settings', ['#menu-settings'], ['#menu-settings']],
            'Module' => [
                static fn (): string => '/settings/modules',
                '/settings/modules',
                ['#menu-settings'],
                ['#menu-settings']
            ],
            'page of a module' => [
                static fn (): string => '/settings/fixture',
                '/settings/fixture',
                ['#menu-settings'],
                ['#menu-settings']
            ],
            'page of a role' => [
                static fn (): string => '/settings/roles/' . self::createRole('Kasse', ['app.users'])->getId(),
                '/settings/roles',
                ['#menu-settings'],
                ['#menu-settings']
            ],
            'page of a user' => [
                static fn (): string => '/users/' . self::createUser('kassenwart@example.org', false, self::PASSWORD)
                    ->getId(),
                '/users',
                [],
                []
            ]
        ];
    }

    /**
     * @param Closure(): string $page
     * @param list<string>      $open
     * @param list<string>      $bold
     */
    #[DataProvider('pages')]
    public function testUI_22_CurrentEntryHighlightedAndItsSubmenuOpen(
        Closure $page,
        string $entry,
        array $open,
        array $bold
    ): void {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');
        $client = self::administratorClient();

        $crawler = $client->request('GET', $page());

        self::assertResponseIsSuccessful();
        self::assertSame([$entry], $crawler->filter('aside a.bg-primary-lt')->extract(['href']));
        self::assertSame([$entry], $crawler->filter('aside [aria-current="page"]')->extract(['href']));
        self::assertCount(0, $crawler->filter('aside a.fw-bold'));
        self::assertSame($bold, $crawler->filter('aside button.fw-bold')->extract(['data-bs-target']));

        $openButtons = $crawler->filter('aside button[aria-expanded="true"]');
        self::assertSame($open, $openButtons->extract(['data-bs-target']));
        self::assertCount(count($open), $crawler->filter('aside .collapse.show'));
    }

    /**
     * @return array<string, array{string, ?string}> current route, route of the entry that holds for it
     */
    public static function routes(): array
    {
        return [
            'equal' => ['a', 'a'],
            'below one' => ['a_show', 'a'],
            'below two nested' => ['a_b_show', 'a_b'],
            'prefix without "_"' => ['ab', null]
        ];
    }

    #[DataProvider('routes')]
    public function testUI_22_LongestMatchingRouteCounts(string $route, ?string $expected): void
    {
        $provider = self::createStub(MenuProviderInterface::class);
        $provider->method('menuItems')->willReturn([
            new MenuItem(new TranslatableMessage('a'), 'a', null),
            new MenuItem(new TranslatableMessage('s'), null, null, submenu: 's'),
            new MenuItem(new TranslatableMessage('a_b'), 'a_b', null, 's')
        ]);
        $checker = self::createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn(true);
        $requestStack = new RequestStack();
        $requestStack->push(new Request(attributes: ['_route' => $route]));

        $menu = new Menu([$provider], $checker, $requestStack);

        self::assertSame($expected, $menu->currentRoute());
    }

    public function testUI_22_SubmenuEntryIsOneButton(): void
    {
        $crawler = self::administratorClient()->request('GET', '/');

        $buttons = $crawler->filter('aside .nav-item button');
        self::assertSame(['#menu-settings'], $buttons->extract(['data-bs-target']));
        self::assertSame('collapse', $buttons->attr('data-bs-toggle'));
        $titles = array_map(trim(...), $buttons->filter('.nav-link-title')->extract(['_text']));
        self::assertSame(['Einstellungen'], $titles);
        self::assertCount(1, $buttons->filter('.nav-link-toggle'));
        self::assertCount(0, $crawler->filter('aside .nav-item button a, aside .nav-item a button'));
        $links = array_map(trim(...), $crawler->filter('aside a')->extract(['_text']));
        self::assertNotContains('Einstellungen', $links);
    }

    public function testUI_22_OneLevelAndUnknownParent(): void
    {
        $core = self::createStub(MenuProviderInterface::class);
        $core->method('menuItems')->willReturn([
            new MenuItem(new TranslatableMessage('a'), 'a', null),
            new MenuItem(new TranslatableMessage('s'), null, null, submenu: 's'),
            new MenuItem(new TranslatableMessage('b'), 'b', null, 's'),
            new MenuItem(new TranslatableMessage('c'), 'c', null, 'a'),
            new MenuItem(new TranslatableMessage('d'), 'd', null, 'unknown')
        ]);
        $module = self::createStub(MenuProviderInterface::class);
        $module->method('menuItems')->willReturn([
            new MenuItem(new TranslatableMessage('m'), null, null, submenu: 'm'),
            new MenuItem(new TranslatableMessage('e'), 'e', null, 'm')
        ]);
        $checker = self::createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn(true);
        $menu = new Menu([$core, $module], $checker, new RequestStack());
        $names = static fn (array $items): array => array_map(
            static fn (MenuItem $item): ?string => $item->route ?? $item->submenu,
            $items
        );

        self::assertSame(['a', 's', 'c', 'd', 'm'], $names($menu->items()));
        self::assertSame(['b'], $names($menu->items('s')));
        self::assertSame(['e'], $names($menu->items('m')));
        self::assertSame([], $menu->items('a'));
    }

    public function testUI_06_EntriesOnlyForWhoMayOpen(): void
    {
        $client = self::userClient();

        $userEntries = $client->request('GET', '/')->filter('aside .nav-link-title')->extract(['_text']);
        $client->getCookieJar()->expire('PHPSESSID');
        $client->loginUser(self::createUser('admin@example.org', true, self::PASSWORD));
        $administratorEntries = $client->request('GET', '/')->filter('aside .nav-link-title')->extract(['_text']);

        self::assertSame(['Dashboard'], $userEntries);
        $expected = ['Dashboard', 'Benutzer', 'Einstellungen', 'Allgemein', 'Rollen', 'Bereiche', 'Module'];
        self::assertSame($expected, $administratorEntries);
    }

    public function testUI_06_SubmenuShownForOneEntryUnderIt(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');

        $menu = self::menu(self::userClient()->request('GET', '/'));

        self::assertSame(['/' => [], '/fixture' => [], 'Einstellungen' => ['/settings/fixture']], $menu);
    }

    /**
     * @return array<string, list<string>> link of each entry of the top level, or the text of its button when it has
     *                                     a submenu => links of those under it
     */
    private static function menu(Crawler $crawler): array
    {
        self::assertResponseIsSuccessful();
        $menu = [];
        foreach ($crawler->filterXPath('//aside//ul[not(ancestor::ul)]/li') as $entry) {
            $entry = new Crawler($entry);
            $button = $entry->filter('button');
            if ($button->count() > 0) {
                $menu[trim($button->text())] = array_values($entry->filter('a')->extract(['href']));
            } else {
                $menu[(string) $entry->filter('a')->attr('href')] = [];
            }
        }

        return $menu;
    }
}
