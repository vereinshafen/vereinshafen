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
}
