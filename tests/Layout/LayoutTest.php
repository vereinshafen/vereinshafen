<?php

namespace Vereinshafen\Tests\Layout;

use Closure;
use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;

final class LayoutTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    public function testUI_02_LogoInMenuAndTab(): void
    {
        $client = self::administratorClient();
        $crawler = $client->request('GET', '/');
        self::assertResponseIsSuccessful();

        $menuLogo = $crawler->filter('aside')->first()->filter('img')->first()->attr('src');
        $icon = $crawler->filter('link[rel="icon"]')->attr('href');
        $logo = (string) file_get_contents($client->getKernel()->getProjectDir() . '/assets/images/logo.svg');

        foreach (['menu' => $menuLogo, 'icon' => $icon] as $place => $url) {
            self::assertNotNull($url, $place);
            $client->request('GET', $url);
            self::assertResponseIsSuccessful($place);
            self::assertResponseHeaderSame('Content-Type', 'image/svg+xml', $place);
            self::assertSame($logo, $client->getInternalResponse()->getContent(), $place);
        }
    }

    #[SkipDatabaseRollback]
    public function testUI_25_ErrorPageWithoutDatabase(): void
    {
        self::clientWithoutUser();
        self::ensureKernelShutdown();
        $databaseUrl = getenv('DATABASE_URL');
        self::assertIsString($databaseUrl);
        self::putDatabaseUrl('postgresql://test:test@127.0.0.1:1/test?serverVersion=19&charset=utf8');

        try {
            $crawler = self::createClient(['debug' => false])->request('GET', '/login');

            self::assertResponseStatusCodeSame(500);
            self::assertSelectorTextSame('h1', 'Hier ist etwas schiefgelaufen');
            self::assertSelectorTextContains('body', 'Das hat nicht geklappt. Versuch es später noch einmal.');
            self::assertNotEmpty($crawler->filter('head link[rel="icon"]')->attr('href'));
        } finally {
            self::putDatabaseUrl($databaseUrl);
        }
    }

    /**
     * Each case: a closure that stores the entry and gives the address of its page, the link of the list and its name.
     *
     * @return array<string, array{Closure(): string, string, string}>
     */
    public static function pagesBelowList(): array
    {
        return [
            'user' => [
                static fn (): string => '/users/' . self::createUser('kasse@example.org', false, self::PASSWORD)
                    ->getId(),
                '/users',
                'Benutzer'
            ],
            'role' => [
                static fn (): string => '/settings/roles/' . self::createRole('Kasse', ['app.users'])->getId(),
                '/settings/roles',
                'Rollen'
            ],
            'area' => [
                static fn (): string => '/settings/areas/' . self::createArea('Jugend')->getId(),
                '/settings/areas',
                'Bereiche'
            ]
        ];
    }

    /**
     * @param Closure(): string $page
     */
    #[DataProvider('pagesBelowList')]
    public function testUI_08_LinkBackToList(Closure $page, string $list, string $name): void
    {
        $client = self::administratorClient();

        $links = self::linksAboveTitle($client->request('GET', $page()));

        self::assertCount(1, $links);
        self::assertSame($list, $links->attr('href'));
        self::assertSame($name, trim($links->text()));
        self::assertCount(1, $links->filter('svg[aria-hidden="true"]'), 'The arrow is hidden from screen readers.');
    }

    public function testUI_08_NoLinkOnPagesInMenu(): void
    {
        $client = self::administratorClient();
        $pages = $client->request('GET', '/')->filter('aside ul a[href]')->extract(['href']);
        self::assertNotEmpty($pages);

        foreach (array_unique($pages) as $page) {
            self::assertCount(0, self::linksAboveTitle($client->request('GET', $page)), $page);
        }
    }

    public function testUI_28_PageTitleIsMenuEntry(): void
    {
        $client = self::administratorClient();
        $links = $client->request('GET', '/')->filter('aside ul a[href]');
        $entries = array_combine(
            $links->extract(['href']),
            $links->each(static fn (Crawler $link): string => trim($link->text()))
        );
        self::assertContains('Allgemein', $entries);

        $titles = [];
        foreach ($entries as $page => $entry) {
            $crawler = $client->request('GET', $page);
            self::assertResponseIsSuccessful($page);
            $title = trim($crawler->filter('h1.page-title')->text(''));
            $tab = trim($crawler->filter('title')->text(''));
            $titles[$page] = [$title, str_starts_with($tab, $entry) ? $entry : $tab];
        }

        $expected = array_map(static fn (string $entry): array => [$entry, $entry], $entries);
        self::assertSame($expected, $titles);
    }

    /**
     * Checks that the page came with one title and gives the links that stand before the title, at its level.
     */
    private static function linksAboveTitle(Crawler $crawler): Crawler
    {
        self::assertResponseIsSuccessful();
        $title = '//*[contains(@class, "page-body")]//h1[contains(concat(" ", @class, " "), " page-title ")]';
        self::assertCount(1, $crawler->filterXPath($title));

        return $crawler->filterXPath($title . '/preceding-sibling::*/descendant-or-self::a');
    }

    private static function putDatabaseUrl(string $url): void
    {
        $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = $url;
        putenv('DATABASE_URL=' . $url);
    }
}
