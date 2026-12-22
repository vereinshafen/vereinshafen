<?php

namespace Vereinshafen\Core\Tests\Listing;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Area\AreaService;
use Vereinshafen\Core\Listing\ListQuery;
use Vereinshafen\Core\Listing\ListRegistry;
use Vereinshafen\Core\Listing\ListSelection;
use Vereinshafen\Core\Tests\Support\AccessFixture;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\BulkTestList;
use Vereinshafen\Core\Tests\Support\CsrfTokens;
use Vereinshafen\Core\Tests\Support\TestPrincipal;
use Vereinshafen\Core\Tests\Support\TestRightProvider;

/**
 * The selection of a list and the bulk POST of its action, with the test list
 * core.test_bulk (the areas that are not archived, filter "odd").
 */
final class ListBulkTest extends WebTestCase
{
    private const string ADDRESS = '/system/lists/' . BulkTestList::NAME . '/bulk';

    /**
     * @param list<string>|null     $ticked   names of the ticked areas, null for "all hits"
     * @param array<string, string> $filters
     * @param list<string>|null     $expected names of the areas selected, null for every odd area that is not archived
     */
    #[Test]
    #[DataProvider('selections')]
    public function FIN_21_SelectionIds(?array $ticked, string $search, array $filters, ?array $expected): void
    {
        $client = self::createClient();
        $ids = $this->createAreas($client, 60, ['Bereich 02', 'Bereich 12']);
        $container = $client->getContainer();
        /** @var ListRegistry $registry */
        $registry = $container->get(ListRegistry::class);
        /** @var ListQuery $query */
        $query = $container->get(ListQuery::class);

        $selection = new ListSelection(
            $registry->get(BulkTestList::NAME),
            $query,
            $ticked === null ? null : array_map(static fn(string $name): int => $ids[$name], $ticked),
            $search,
            $filters
        );

        if ($expected === null) {
            /** @var EntityManagerInterface $entityManager */
            $entityManager = $container->get(EntityManagerInterface::class);
            $want = [];
            foreach ($entityManager->getRepository(Area::class)->findAll() as $area) {
                if (!$area->isArchived() && (int) $area->getId() % 2 === 1) {
                    $want[] = (int) $area->getId();
                }
            }
            self::assertGreaterThan(25, count($want), 'The filter does not reach past the first page.');
        } else {
            $want = array_map(static fn(string $name): int => $ids[$name], $expected);
        }
        sort($want);

        self::assertSame($ticked === null, $selection->isAllHits());
        self::assertSame($want, $selection->ids());
    }

    /** @return iterable<string, array{list<string>|null, string, array<string, string>, list<string>|null}> */
    public static function selections(): iterable
    {
        yield 'ticked' => [['Bereich 07', 'Bereich 01', 'Bereich 40'], '', [], ['Bereich 01', 'Bereich 07', 'Bereich 40']];
        yield 'ticked outside restriction' => [['Bereich 01', 'Bereich 02', 'Bereich 12'], '', [], ['Bereich 01']];
        yield 'all hits with search' => [
            null,
            'reich 1',
            [],
            ['Bereich 10', 'Bereich 11', 'Bereich 13', 'Bereich 14', 'Bereich 15', 'Bereich 16', 'Bereich 17', 'Bereich 18', 'Bereich 19'],
        ];
        yield 'all hits with filter' => [null, '', ['odd' => 'yes'], null];
    }

    #[Test]
    #[DataProvider('refusals')]
    public function FIN_21_BulkPostRefused(bool $withRight, bool $validToken, string $return, int $status, ?string $location): void
    {
        $client = self::createClient();
        $ids = $this->createAreas($client, 3);
        $container = $client->getContainer();
        $role = AccessFixture::role($container, 'Leser', [TestRightProvider::READ]);
        AccessFixture::grant($container, $role, 'member:1', AccessFixture::area($container, 'Leser-Bereich'));
        AdminFixture::logIn($client);
        $token = $validToken ? CsrfTokens::of($client, 'list-bulk-' . BulkTestList::NAME) : 'falsch';

        $post = static fn() => $client->request('POST', self::ADDRESS, [
            'bulk' => ['choice' => 'two', '_token' => $token],
            'ids' => [(string) $ids['Bereich 01'], (string) $ids['Bereich 02']],
            'return' => $return,
        ]);
        if ($withRight) {
            $post();
        } else {
            new TestPrincipal('member:1')->during($client, $post);
        }

        if ($location !== null) {
            self::assertResponseRedirects($location, $status);
        } else {
            self::assertResponseStatusCodeSame($status);
        }
        if (!$withRight || !$validToken) {
            /** @var BulkTestList $list */
            $list = $client->getContainer()->get(BulkTestList::class);
            self::assertSame([], $list->calls, 'The handler ran.');
        }
        if (!$validToken) {
            $page = $client->followRedirect();
            self::assertCount(1, $page->filter('.alert-danger'), 'The page shows no error message for the invalid token.');
            self::assertCount(0, $page->filter('.alert-success'), 'The page reports a change.');
        }
    }

    /** @return iterable<string, array{bool, bool, string, int, string|null}> */
    public static function refusals(): iterable
    {
        yield 'without the right of the action' => [false, true, '/system/areas', 403, null];
        yield 'invalid token' => [true, false, '/system/areas', 303, '/system/areas'];
        yield 'return to //host' => [true, true, '//evil.example/system/areas', 303, '/'];
        yield 'return to https://host' => [true, true, 'https://evil.example/system/areas', 303, '/'];
    }

    #[Test]
    public function FIN_22_ResultAsMessages(): void
    {
        $client = self::createClient();
        $ids = $this->createAreas($client, 5);
        AdminFixture::logIn($client);
        $return = '/system/areas?q=Bereich&sort=-name&filters%5Bodd%5D=yes';

        $client->request('POST', self::ADDRESS, [
            'bulk' => ['choice' => 'two', '_token' => CsrfTokens::of($client, 'list-bulk-' . BulkTestList::NAME)],
            'ids' => [(string) $ids['Bereich 03'], (string) $ids['Bereich 01']],
            'return' => $return,
        ]);

        self::assertResponseRedirects($return, 303);
        /** @var BulkTestList $list */
        $list = $client->getContainer()->get(BulkTestList::class);
        $expected = [$ids['Bereich 01'], $ids['Bereich 03']];
        sort($expected);
        self::assertCount(1, $list->calls, 'The handler did not run once.');
        self::assertSame($expected, $list->calls[0]['ids'], 'The handler got other ids.');
        self::assertEquals(['choice' => 'two'], $list->calls[0]['data'], 'The handler got other form data.');

        $page = $client->followRedirect();
        self::assertStringContainsString('2 Bereiche geändert.', $page->filter('.alert-success')->text(''), 'The page does not show the changed count.');
        self::assertStringContainsString('1 nicht geändert: Grund A 1', $page->filter('.alert-warning')->text(''), 'The page does not show what was left out.');
    }

    /**
     * Creates "Bereich 01" to "Bereich <count>" and archives the given ones.
     *
     * @param list<string> $archived
     *
     * @return array<string, int> id by name
     */
    private function createAreas(KernelBrowser $client, int $count, array $archived = []): array
    {
        /** @var AreaService $areas */
        $areas = $client->getContainer()->get(AreaService::class);
        $ids = [];
        for ($i = 1; $i <= $count; ++$i) {
            $name = sprintf('Bereich %02d', $i);
            $area = $areas->create($name);
            if (in_array($name, $archived, true)) {
                $areas->archive($area);
            }
            $ids[$name] = (int) $area->getId();
        }

        return $ids;
    }
}
