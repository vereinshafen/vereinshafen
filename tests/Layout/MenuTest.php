<?php

namespace Vereinshafen\Tests\Layout;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Yaml\Yaml;
use Vereinshafen\Tests\ModulesDirectory;

final class MenuTest extends WebTestCase
{
    use ModulesDirectory;

    public function testMOD_09_ModuleMenuEntryAfterCoreEntries(): void
    {
        self::copyModule('fixture-v1');
        $client = self::createClient();
        $coreEntries = self::menuEntries($client->request('GET', '/'));

        self::enableModules('fixture');
        $entries = self::menuEntries($client->request('GET', '/'));

        $translations = Yaml::parseFile(dirname(__DIR__) . '/Module/fixtures/fixture-v1/translations/fixture.de.yaml');
        $pageUrl = self::getContainer()->get(UrlGeneratorInterface::class)->generate('fixture_page');
        self::assertNotSame([], $coreEntries);
        self::assertSame([...$coreEntries, [$translations['menu']['page'], $pageUrl]], $entries);
    }

    /**
     * @return list<array{string, string|null}> label and link of each entry of the menu on the left
     */
    private static function menuEntries(Crawler $crawler): array
    {
        self::assertResponseIsSuccessful();

        return $crawler->filter('aside .navbar-nav a.nav-link')->each(
            static fn (Crawler $link): array => [trim($link->text()), $link->attr('href')]
        );
    }
}
