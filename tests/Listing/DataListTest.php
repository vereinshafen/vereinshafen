<?php

namespace Vereinshafen\Core\Tests\Listing;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Area\AreaService;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\BulkTestList;
use Vereinshafen\Core\Tests\Support\TestPrincipal;
use Vereinshafen\Core\Tests\Support\TestRightProvider;

/**
 * The list component Core:DataList, rendered through the Live Component test
 * helper with the list of areas; the selection with the test list
 * core.test_bulk.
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
        self::assertSame(array_slice($names, 0, 25), $rows, 'The first page lists the areas by name.');

        $component->set('search', 'reich 27');
        self::assertSame(['Bereich 27'], $this->rows($component->render()->crawler()), 'Search narrows the rows.');

        $component->set('search', '');
        $component->set('sort', '-name');
        $rows = $this->rows($component->render()->crawler());
        self::assertSame(array_reverse(array_slice($names, 2)), $rows, 'Sort "-name" lists the names descending.');

        $component->set('sort', 'name');
        $component->set('page', 2);
        self::assertSame(array_slice($names, 25), $this->rows($component->render()->crawler()), 'Page 2 lists the rest.');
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

    #[Test]
    public function FIN_21_TicksRows(): void
    {
        $client = self::createClient();
        $admin = AdminFixture::create($client);
        $this->createAreas($client, 30);
        $component = $this->bulkList($client)->actingAs($admin, AdminFixture::FIREWALL);

        $first = $this->rowIds($component->render()->crawler());
        self::assertCount(25, $first, 'The first page does not offer a checkbox per row.');

        $component->set('selected', [$first[0], $first[2], $first[4]]);
        self::assertSame([$first[0], $first[2], $first[4]], $this->checkedIds($component->render()->crawler()), 'Ticked rows are not checked.');

        $component->set('selected', [$first[0], $first[4]]);
        self::assertSame([$first[0], $first[4]], $this->checkedIds($component->render()->crawler()), 'An unticked row stays checked.');

        $component->set('page', 2);
        $second = $this->rowIds($component->render()->crawler());
        self::assertNotEmpty($second);
        self::assertSame([], array_intersect($first, $second), 'Page 2 shows rows of page 1.');

        $component->set('selected', [$second[0]]);
        $crawler = $component->render()->crawler();
        self::assertSame(2, $this->props($crawler)['page'] ?? null, 'Ticking a row on page 2 leaves page 2.');
        self::assertSame($second, $this->rowIds($crawler), 'Ticking a row on page 2 shows other rows.');
        self::assertSame([$second[0]], $this->checkedIds($crawler), 'The row ticked on page 2 is not checked.');
        self::assertStringContainsString('1 ausgewählt', $crawler->filter('form[data-bulk-bar]')->text(''), 'The bar does not count the ticked row.');
    }

    #[Test]
    public function FIN_21_AllHits(): void
    {
        $client = self::createClient();
        $admin = AdminFixture::create($client);
        $this->createAreas($client, 60);
        $component = $this->bulkList($client)->actingAs($admin, AdminFixture::FIREWALL);

        $component->set('search', 'Bereich');
        $component->set('filters', ['odd' => 'yes']);
        $component->set('sort', '-name');
        $crawler = $component->render()->crawler();
        $hits = $this->hits($client);
        self::assertGreaterThan(25, $hits, 'The odd areas fit on one page.');
        $page = $this->rowIds($crawler);
        self::assertCount(25, $page);

        $component->set('selected', $page);
        $crawler = $component->render()->crawler();
        $offer = $crawler->filter('[data-all-hits]');
        self::assertCount(1, $offer, 'All hits are not offered with the whole page ticked.');
        self::assertStringContainsString(sprintf('Alle %d Treffer auswählen', $hits), $offer->text());

        $component->call('selectAllHits');
        $crawler = $component->render()->crawler();
        $bar = $crawler->filter('form[data-bulk-bar]');
        self::assertCount(1, $bar, 'The bar is missing.');
        self::assertStringContainsString(sprintf('%d ausgewählt', $hits), $bar->text(), 'The bar does not count all hits.');
        self::assertSame('1', $this->hidden($bar, 'all'), 'The bar does not send all=1.');
        self::assertSame('Bereich', $this->hidden($bar, 'q'), 'The bar does not send the search.');
        self::assertSame('-name', $this->hidden($bar, 'sort'), 'The bar does not send the order.');
        self::assertSame('yes', $this->hidden($bar, 'filters[odd]'), 'The bar does not send the filter.');
    }

    /** @param array<string, mixed> $change prop => new value */
    #[Test]
    #[DataProvider('scopeChanges')]
    public function FIN_21_ScopeChangeClearsSelection(array $change): void
    {
        $client = self::createClient();
        $admin = AdminFixture::create($client);
        $this->createAreas($client, 30);
        $component = $this->bulkList($client)->actingAs($admin, AdminFixture::FIREWALL);

        $page = $this->rowIds($component->render()->crawler());
        $component->set('selected', $page);
        $component->call('selectAllHits');
        $props = $this->props($component->render()->crawler());
        self::assertTrue($props['allHits'] ?? null, 'All hits were not chosen.');

        foreach ($change as $prop => $value) {
            $component->set($prop, $value);
        }

        $crawler = $component->render()->crawler();
        $props = $this->props($crawler);
        self::assertSame([], $props['selected'] ?? null, 'The selection stays.');
        self::assertFalse($props['allHits'] ?? null, '"All hits" stays.');
        self::assertSame([], $this->checkedIds($crawler), 'A row stays checked.');
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function scopeChanges(): iterable
    {
        yield 'page' => [['page' => 2]];
        yield 'search' => [['search' => 'Bereich 1']];
        yield 'filter' => [['filters' => ['odd' => 'yes']]];
        yield 'sort' => [['sort' => '-name']];
    }

    #[Test]
    public function FIN_21_SelectionOnlyWithRight(): void
    {
        $client = self::createClient();
        $admin = AdminFixture::create($client);
        $this->createAreas($client, 3);
        $container = $client->getContainer();
        $role = AccessFixture::role($container, 'Leser', [TestRightProvider::READ]);
        AccessFixture::grant($container, $role, 'member:1', AccessFixture::area($container, 'Leser-Bereich'));

        $component = $this->bulkList($client)->actingAs($admin, AdminFixture::FIREWALL);
        $ids = $this->rowIds($component->render()->crawler());
        self::assertNotEmpty($ids, 'The holder of the right sees no checkboxes.');
        $component->set('selected', [$ids[0]]);
        self::assertCount(1, $component->render()->crawler()->filter('form[data-bulk-bar]'), 'The holder of the right sees no bar.');

        $crawler = null;
        new TestPrincipal('member:1')->during($client, function () use ($client, $admin, $ids, &$crawler): void {
            $component = $this->bulkList($client)->actingAs($admin, AdminFixture::FIREWALL);
            $component->set('selected', [$ids[0]]);
            $crawler = $component->render()->crawler();
        });
        self::assertInstanceOf(Crawler::class, $crawler);
        // Three areas plus the reader's own area 'Leser-Bereich'.
        self::assertCount(4, $crawler->filter('tr[data-list-row]'), 'The reader does not see the list.');
        self::assertCount(0, $crawler->filter('input[name="ids[]"]'), 'The reader sees checkboxes.');
        self::assertCount(0, $crawler->filter('form[data-bulk-bar]'), 'The reader sees the bar.');

        $component = $this->liveComponent('Core:DataList', ['list' => 'core.areas', 'returnPath' => '/system/areas'], $client)
            ->actingAs($admin, AdminFixture::FIREWALL);
        $crawler = $component->render()->crawler();
        self::assertGreaterThan(0, $crawler->filter('tr[data-list-row]')->count());
        self::assertCount(0, $crawler->filter('input[name="ids[]"]'), 'A list without a bulk action shows checkboxes.');
        self::assertCount(0, $crawler->filter('form[data-bulk-bar]'), 'A list without a bulk action shows a bar.');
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

    private function bulkList(KernelBrowser $client): TestLiveComponent
    {
        return $this->liveComponent('Core:DataList', ['list' => BulkTestList::NAME, 'returnPath' => '/system/areas'], $client);
    }

    /** @return list<string> the id of each row's checkbox, once each, in the order shown */
    private function rowIds(Crawler $crawler): array
    {
        return array_values(array_unique($crawler->filter('input[name="ids[]"]')->each(
            static fn(Crawler $box): string => (string) $box->attr('value')
        )));
    }

    /** @return list<string> the ids of the checked row checkboxes, once each, in the order shown */
    private function checkedIds(Crawler $crawler): array
    {
        return array_values(array_unique($crawler->filter('input[name="ids[]"]:checked')->each(
            static fn(Crawler $box): string => (string) $box->attr('value')
        )));
    }

    /** @return array<string, mixed> the props the component sends back */
    private function props(Crawler $crawler): array
    {
        $json = $crawler->filter('[data-live-props-value]')->first()->attr('data-live-props-value');
        self::assertIsString($json, 'The component has no props.');
        $props = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($props);

        /* @var array<string, mixed> $props */
        return $props;
    }

    private function hidden(Crawler $bar, string $name): ?string
    {
        $field = $bar->filter(sprintf('input[type="hidden"][name="%s"]', $name));

        return $field->count() > 0 ? $field->attr('value') : null;
    }

    /** The number of areas of the test list matching search "Bereich" and filter "odd". */
    private function hits(KernelBrowser $client): int
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = $client->getContainer()->get(EntityManagerInterface::class);
        $hits = 0;
        foreach ($entityManager->getRepository(Area::class)->findAll() as $area) {
            if (!$area->isArchived() && (int) $area->getId() % 2 === 1 && str_contains($area->getName(), 'Bereich')) {
                ++$hits;
            }
        }

        return $hits;
    }

    /** @return list<string> the names, in the order of their names */
    private function createAreas(KernelBrowser $client, int $count): array
    {
        /** @var AreaService $areas */
        $areas = $client->getContainer()->get(AreaService::class);
        $names = [];
        // Created in reverse, so the rendered order comes from the sort.
        for ($i = $count; $i >= 1; --$i) {
            $name = sprintf('Bereich %02d', $i);
            $areas->create($name);
            $names[] = $name;
        }
        sort($names);

        return $names;
    }

    /** @return list<string> the area name each rendered row shows */
    private function rows(Crawler $crawler): array
    {
        return $crawler->filter('tr[data-list-row]')->each(
            static function (Crawler $row): string {
                if (preg_match('/Bereich \d{2}/', $row->text(), $match) !== 1) {
                    self::fail(sprintf('A row shows no area name: "%s".', $row->text()));
                }

                return $match[0];
            }
        );
    }
}
