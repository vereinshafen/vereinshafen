<?php

namespace Vereinshafen\Tests\Layout;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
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

    private static function putDatabaseUrl(string $url): void
    {
        $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = $url;
        putenv('DATABASE_URL=' . $url);
    }
}
