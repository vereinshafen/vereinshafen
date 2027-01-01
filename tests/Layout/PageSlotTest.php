<?php

namespace Vereinshafen\Tests\Layout;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Vereinshafen\Layout\Api\PageSlotInterface;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;

final class PageSlotTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    /**
     * @param string $block class of the fixture's block
     */
    #[DataProvider('pagesAndBlocks')]
    public function testMOD_11_BlockInPageSlot(string $url, string $block): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');
        $client = self::administratorClient();

        $crawler = $client->request('GET', $url);

        self::assertResponseIsSuccessful();
        $slot = new $block();
        self::assertInstanceOf(PageSlotInterface::class, $slot);
        $html = $slot->html();
        self::assertStringContainsString($html, (string) $client->getInternalResponse()->getContent());
        self::assertCount(1, $crawler->filter('.page-body .fixture-slot strong'));
    }

    /**
     * @return array<string, array{string, string}> page and the fixture's block in its slot
     */
    public static function pagesAndBlocks(): array
    {
        return [
            'dashboard of the core' => ['/', 'Vereinshafen\\Fixture\\FixtureSlot'],
            'page of the fixture' => ['/fixture', 'Vereinshafen\\Fixture\\FixturePageSlot']
        ];
    }
}
