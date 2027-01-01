<?php

namespace Vereinshafen\Tests\Layout;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Layout\Api\MenuProviderInterface;
use Vereinshafen\Layout\Menu;
use Vereinshafen\Layout\Model\MenuItem;
use Vereinshafen\Tests\ModulesDirectory;

final class MenuTest extends WebTestCase
{
    use ModulesDirectory;

    public function testMOD_09_ModuleMenuEntryAfterCoreEntries(): void
    {
        self::copyModule('fixture-v1');
        $client = self::createClient();

        $core = self::menu($client->request('GET', '/'));
        self::enableModules('fixture');
        $withModule = self::menu($client->request('GET', '/'));

        self::assertSame(['/' => [], '/settings' => ['/settings/modules']], $core);
        self::assertSame(
            ['/' => [], '/settings' => ['/settings/modules', '/settings/fixture'], '/fixture' => []],
            $withModule
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function pages(): array
    {
        return [
            'entry' => ['/settings'],
            'entry under another' => ['/settings/modules'],
            'page of a module' => ['/settings/fixture']
        ];
    }

    #[DataProvider('pages')]
    public function testUI_22_CurrentEntryHighlighted(string $url): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');

        $crawler = self::createClient()->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSame([$url], $crawler->filter('aside .nav-item.active > a')->extract(['href']));
        self::assertSame([$url], $crawler->filter('aside [aria-current="page"]')->extract(['href']));
    }

    public function testUI_22_OneLevelAndUnknownParent(): void
    {
        $items = [
            new MenuItem(new TranslatableMessage('a'), 'a'),
            new MenuItem(new TranslatableMessage('b'), 'b', 'a'),
            new MenuItem(new TranslatableMessage('c'), 'c', 'b'),
            new MenuItem(new TranslatableMessage('d'), 'd', 'unknown')
        ];
        $provider = self::createStub(MenuProviderInterface::class);
        $provider->method('menuItems')->willReturn($items);
        $menu = new Menu([$provider]);

        self::assertSame(['a', 'c', 'd'], array_column($menu->items(), 'route'));
        self::assertSame(['b'], array_column($menu->items('a'), 'route'));
        self::assertSame([], $menu->items('b'));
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
