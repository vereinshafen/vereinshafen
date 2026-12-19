<?php

namespace Vereinshafen\Core\Tests\Listing;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;
use Vereinshafen\Core\Area\AreaService;
use Vereinshafen\Core\Tests\Support\AdminFixture;

/**
 * The list component Core:DataList, rendered through the Live Component test
 * helper with the list of areas.
 */
final class DataListTest extends WebTestCase
{
    #[Test]
    public function UI_03_DataListSearchesSortsPages(): void
    {
        $client = self::createClient();
        $admin = AdminFixture::create($client);
        $names = $this->createAreas($client, 27);

        $component = $this->liveComponent('Core:DataList', ['list' => 'core.areas'], $client)
            ->actingAs($admin, AdminFixture::FIREWALL);

        $rows = $this->rows($component->render()->crawler());
        self::assertSame(\array_slice($names, 0, 25), $rows, 'The first page lists the areas by name.');

        $component->set('search', 'reich 27');
        self::assertSame(['Bereich 27'], $this->rows($component->render()->crawler()), 'Search narrows the rows.');

        $component->set('search', '');
        $component->set('sort', '-name');
        $rows = $this->rows($component->render()->crawler());
        self::assertSame(array_reverse(\array_slice($names, 2)), $rows, 'Sort "-name" lists the names descending.');

        $component->set('sort', 'name');
        $component->set('page', 2);
        self::assertSame(\array_slice($names, 25), $this->rows($component->render()->crawler()), 'Page 2 lists the rest.');
    }

    #[Test]
    public function UI_03_DataListRefusesWithoutAccess(): void
    {
        $client = self::createClient();
        AdminFixture::create($client);
        $this->createAreas($client, 3);
        // The refusal reaches the test as the exception, not as an error page.
        $client->catchExceptions(false);

        $html = null;
        try {
            $html = (string) $this->liveComponent('Core:DataList', ['list' => 'core.areas'], $client)->render();
        } catch (AccessDeniedException) {
            // Refused.
        }

        self::assertNull($html, 'The list was rendered without a login.');
    }

    /**
     * The Live Component test helper. It is used through an anonymous test
     * case, declared only when this runs, so the test suite still loads while
     * the Live Component package is not installed.
     *
     * @param array<string, mixed> $data
     */
    private function liveComponent(string $name, array $data, KernelBrowser $client): TestLiveComponent
    {
        $helper = new class('liveComponent') extends WebTestCase {
            use InteractsWithLiveComponents;

            /** @param array<string, mixed> $data */
            public function create(string $name, array $data, KernelBrowser $client): TestLiveComponent
            {
                return $this->createLiveComponent($name, $data, $client);
            }
        };

        return $helper->create($name, $data, $client);
    }

    /** @return list<string> the names, in the order of their names */
    private function createAreas(KernelBrowser $client, int $count): array
    {
        /** @var AreaService $areas */
        $areas = $client->getContainer()->get(AreaService::class);
        $names = [];
        // Created in reverse, so the rendered order comes from the sort.
        for ($i = $count; $i >= 1; --$i) {
            $name = \sprintf('Bereich %02d', $i);
            $areas->create($name);
            $names[] = $name;
        }
        sort($names);

        return $names;
    }

    /** @return list<string> the area name each rendered row shows */
    private function rows(Crawler $crawler): array
    {
        return array_values($crawler->filter('tr[data-list-row]')->each(
            static function (Crawler $row): string {
                if (1 !== preg_match('/Bereich \d{2}/', $row->text(), $match)) {
                    self::fail(\sprintf('A row shows no area name: "%s".', $row->text()));
                }

                return $match[0];
            },
        ));
    }
}
