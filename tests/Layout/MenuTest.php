<?php

namespace Vereinshafen\Tests\Layout;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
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

        self::assertSame(['/' => [], '/users' => [], '/settings' => ['/settings/modules']], $core);
        self::assertSame(
            ['/' => [], '/fixture' => [], '/users' => [], '/settings' => ['/settings/modules', '/settings/fixture']],
            $withModule
        );
    }

    public function testUI_26_MenuByPriority(): void
    {
        self::copyModule('fixture-v1');
        self::copyModule('priority', 'priority');
        self::enableModules('fixture', 'priority');

        $menu = self::menu(self::administratorClient()->request('GET', '/'));

        self::assertSame(['/', '/priority', '/fixture', '/users', '/settings'], array_keys($menu));
    }

    /**
     * @return array<string, array{string, list<string>, list<string>}> page, open submenus, bold entries
     */
    public static function pages(): array
    {
        return [
            'entry without others under it' => ['/', [], []],
            'entry' => ['/settings', ['#menu-settings'], []],
            'entry under another' => ['/settings/modules', ['#menu-settings'], ['/settings']],
            'page of a module' => ['/settings/fixture', ['#menu-settings'], ['/settings']]
        ];
    }

    /**
     * @param list<string> $open
     * @param list<string> $bold
     */
    #[DataProvider('pages')]
    public function testUI_22_CurrentEntryHighlightedAndItsSubmenuOpen(string $url, array $open, array $bold): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');

        $crawler = self::administratorClient()->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSame([$url], $crawler->filter('aside a.bg-primary-lt')->extract(['href']));
        self::assertSame([$url], $crawler->filter('aside [aria-current="page"]')->extract(['href']));
        self::assertSame($bold, $crawler->filter('aside a.fw-bold')->extract(['href']));

        $openButtons = $crawler->filter('aside button[aria-expanded="true"]');
        self::assertSame($open, $openButtons->extract(['data-bs-target']));
        self::assertCount(count($open), $crawler->filter('aside .collapse.show'));
    }

    public function testUI_22_ArrowOnlyWithSubmenuAndNamesItsEntry(): void
    {
        $crawler = self::administratorClient()->request('GET', '/');

        $arrows = $crawler->filter('aside button[data-bs-toggle="collapse"]');
        self::assertSame(['Untermenü von Einstellungen'], $arrows->extract(['aria-label']));
    }

    public function testUI_22_OneLevelAndUnknownParent(): void
    {
        $items = [
            new MenuItem(new TranslatableMessage('a'), 'a', null),
            new MenuItem(new TranslatableMessage('b'), 'b', null, 'a'),
            new MenuItem(new TranslatableMessage('c'), 'c', null, 'b'),
            new MenuItem(new TranslatableMessage('d'), 'd', null, 'unknown')
        ];
        $provider = self::createStub(MenuProviderInterface::class);
        $provider->method('menuItems')->willReturn($items);
        $checker = self::createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn(true);
        $menu = new Menu([$provider], $checker);

        self::assertSame(['a', 'c', 'd'], array_column($menu->items(), 'route'));
        self::assertSame(['b'], array_column($menu->items('a'), 'route'));
        self::assertSame([], $menu->items('b'));
    }

    public function testUI_06_EntriesOnlyForWhoMayOpen(): void
    {
        $client = self::userClient();

        $userEntries = $client->request('GET', '/')->filter('aside .nav-link-title')->extract(['_text']);
        $client->getCookieJar()->expire('PHPSESSID');
        $client->loginUser(self::createUser('admin@example.org', true, self::PASSWORD));
        $administratorEntries = $client->request('GET', '/')->filter('aside .nav-link-title')->extract(['_text']);

        self::assertSame(['Dashboard'], $userEntries);
        self::assertSame(['Dashboard', 'Benutzer', 'Einstellungen', 'Module'], $administratorEntries);
    }

    public function testUI_06_HiddenParentTopLevel(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');

        $menu = self::menu(self::userClient()->request('GET', '/'));

        self::assertSame(['/' => [], '/fixture' => [], '/settings/fixture' => []], $menu);
    }

    /**
     * @return array<string, list<string>> link of each entry of the top level => links of those under it
     */
    private static function menu(Crawler $crawler): array
    {
        self::assertResponseIsSuccessful();
        $menu = [];
        foreach ($crawler->filterXPath('//aside//ul[not(ancestor::ul)]/li') as $entry) {
            $links = new Crawler($entry)->filter('a')->extract(['href']);
            $menu[$links[0]] = array_values(array_slice($links, 1));
        }

        return $menu;
    }
}
