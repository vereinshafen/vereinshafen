<?php

namespace Vereinshafen\Core\Tests\Finance;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Money\Euro;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Core\Tests\Support\TestPrincipal;
use Vereinshafen\Finance\Account\AccountKinds;
use Vereinshafen\Finance\Booking\BookingService;
use Vereinshafen\Finance\Category\Category;
use Vereinshafen\Finance\Category\CategoryKind;
use Vereinshafen\Finance\FinanceModule;

final class StatementPagesTest extends FinanceTestCase
{
    private const string PAGE = '/finance/statement';

    #[Test]
    public function EUR_01_PeriodAndAreas(): void
    {
        [$club, $festival, $youth] = [self::area(), self::area('Sommerfest'), self::area('Jugend')];
        $giro = self::storeAccount(openedOn: '2024-01-01');
        $youthAccount = self::storeAccount('Jugendkasse', $youth, openedOn: '2024-01-01');
        $fees = self::storeCategory('Beiträge Test', CategoryKind::Income, 50);
        $stage = self::storeCategory('Bühne Test', CategoryKind::Expense, 51);
        self::storeBooking($giro, 5000, '2025-03-01', parts: [[$club, $fees, 5000]]);
        self::storeBooking($giro, -2000, '2025-04-01', parts: [[$festival, $stage, -2000]]);
        self::storeBooking($giro, 700, '2025-07-01', parts: [[$club, $fees, 700]]);
        self::storeBooking($giro, 1000, '2024-06-01', parts: [[$club, $fees, 1000]]);
        self::storeBooking($youthAccount, 30000, '2025-05-01', parts: [[$youth, $fees, 30000]]);
        $reader = self::principal('member:1', [FinanceModule::READ], $club, $festival);
        $all = [$club, $festival, $youth];

        // The year, with the id of an area the account may not read in the address.
        $page = $this->statement($reader, ['year' => '2025'], ...$all);
        self::assertResponseStatusCodeSame(200);
        $offered = $page->filter('input[name="areas[]"]')->each(static fn(Crawler $input): int => (int) $input->attr('value'));
        sort($offered);
        self::assertSame(self::ids($club, $festival), $offered, 'The page does not offer exactly the readable areas.');
        $numbers = self::numbers($page);
        self::assertSame(5700, self::number($numbers, $fees));
        self::assertSame(-2000, self::number($numbers, $stage));
        self::assertSame(3700, self::number($numbers, $fees, $stage), 'The surplus is wrong.');

        $page = $this->statement($reader, ['year' => '2024'], $club);
        self::assertResponseStatusCodeSame(200);
        $numbers = self::numbers($page);
        self::assertSame(1000, self::number($numbers, $fees));
        self::assertArrayNotHasKey(self::key($stage), $numbers, 'A category without a booking in the period is shown.');

        // An own period, both days included.
        $page = $this->statement($reader, ['from' => '2025-03-01', 'to' => '2025-06-30'], $club, $festival);
        self::assertResponseStatusCodeSame(200);
        $numbers = self::numbers($page);
        self::assertSame(5000, self::number($numbers, $fees));
        self::assertSame(3000, self::number($numbers, $fees, $stage), 'The surplus is wrong.');

        $numbers = self::numbers($this->statement($reader, ['year' => '2025'], $festival));
        self::assertSame(-2000, self::number($numbers, $stage));
        self::assertArrayNotHasKey(self::key($fees), $numbers, 'An area that is not chosen counts.');

        $page = $this->statement($reader, ['from' => '2025-06-30', 'to' => '2025-03-01'], $club, $festival);
        $errors = 0;
        foreach (['from', 'to'] as $field) {
            $row = $page->filter(sprintf('[name="%s"]', $field))->first()->closest('.mb-3, [class*="col"]');
            $errors += $row === null ? 0 : $row->filter('.invalid-feedback')->count();
        }
        self::assertGreaterThan(0, $errors, 'No error stands at the period.');
        self::assertSame([], self::numbers($page), 'A statement is shown for a period that ends before it begins.');
    }

    #[Test]
    public function EUR_04_Warning(): void
    {
        $club = self::area();
        $giro = self::storeAccount(openedOn: '2024-01-01');
        $fees = self::storeCategory('Beiträge Test', CategoryKind::Income, 50);
        self::storeBooking($giro, 5000, '2025-03-01', 'Liegegeld', 'Liegegeld', [[$club, $fees, 5000]]);
        self::storeBooking($giro, 1200, '2025-04-01', 'Spendendose', 'Spendendose');
        self::storeBooking($giro, -340, '2025-05-01', 'Kontogebühr', 'Kontogebühr');
        self::storeBooking($giro, -900, '2024-05-01', 'Porto', 'Porto');

        $page = $this->client->request('GET', self::PAGE, ['year' => '2025', 'areas' => self::ids($club)]);
        self::assertResponseStatusCodeSame(200);
        $warning = $page->filter('.alert-warning');
        self::assertCount(1, $warning, 'There is not exactly one warning.');
        self::assertMatchesRegularExpression('/(?<!\d)2 Buchungen/u', $warning->text());

        $links = $warning->filter('a');
        self::assertCount(1, $links, 'The warning has not exactly one link.');
        $bookings = $this->client->click($links->link());
        self::assertResponseStatusCodeSame(200);
        $text = $bookings->filter('main')->text();
        foreach (['Spendendose', 'Kontogebühr'] as $shown) {
            self::assertStringContainsString($shown, $text);
        }
        foreach (['Liegegeld', 'Porto'] as $hidden) {
            self::assertStringNotContainsString($hidden, $text);
        }
    }

    #[Test]
    public function UI_08_StatementTakesTypedDates(): void
    {
        $club = self::area();
        $giro = self::storeAccount(openedOn: '2024-01-01');
        $fees = self::storeCategory('Beiträge Test', CategoryKind::Income, 50);
        self::storeBooking($giro, 5000, '2025-03-01', parts: [[$club, $fees, 5000]]);
        self::storeBooking($giro, 700, '2025-07-01', parts: [[$club, $fees, 700]]);
        $reader = self::principal('member:1', [FinanceModule::READ], $club);

        // Typed as TT.MM.JJJJ: the same statement as from an ISO link, and its links stay ISO.
        foreach (['typed' => ['01.03.2025', '30.06.2025'], 'ISO link' => ['2025-03-01', '2025-06-30']] as $way => [$from, $to]) {
            $page = $this->statement($reader, ['from' => $from, 'to' => $to], $club);
            self::assertResponseStatusCodeSame(200);
            self::assertSame(0, $page->filter('.invalid-feedback')->count(), sprintf('The period %s is refused.', $way));
            self::assertSame(5000, self::number(self::numbers($page), $fees), sprintf('The period %s counts other bookings.', $way));
            self::assertSame('01.03.2025', $page->filter('input[name="from"]')->attr('value'), sprintf('"Von" does not show the day %s as TT.MM.JJJJ.', $way));
            self::assertSame('30.06.2025', $page->filter('input[name="to"]')->attr('value'), sprintf('"Bis" does not show the day %s as TT.MM.JJJJ.', $way));

            foreach (['pdf', 'table', 'bookings'] as $target) {
                $links = $page->filter(sprintf('main a[href*="/finance/statement/%s"]', $target));
                self::assertGreaterThan(0, $links->count(), sprintf('The statement has no link to "%s".', $target));
                foreach ($links->each(static fn(Crawler $link): string => (string) $link->attr('href')) as $href) {
                    parse_str((string) parse_url($href, PHP_URL_QUERY), $query);
                    self::assertSame(['2025-03-01', '2025-06-30'], [$query['from'] ?? null, $query['to'] ?? null], sprintf('A link to "%s" does not carry the period as ISO.', $target));
                }
            }
        }

        // An impossible day is refused at its field.
        $page = $this->statement($reader, ['from' => '31.02.2025', 'to' => '30.06.2025'], $club);
        $row = $page->filter('[name="from"]')->first()->closest('.mb-3, [class*="col"]');
        self::assertNotNull($row, '"Von" stands in no form row.');
        self::assertGreaterThan(0, $row->filter('.invalid-feedback')->count(), 'No error stands at "Von".');
        self::assertSame([], self::numbers($page), 'A statement is shown for an impossible day.');
    }

    #[Test]
    public function FIN_21_StatementBookingsWithoutSelection(): void
    {
        $club = self::area();
        $giro = self::storeAccount();
        self::storeBooking($giro, -2000, '2025-04-01', 'Plakate', parts: [[$club, self::storeCategory('Druck Test'), -2000]]);
        self::storeBooking($giro, -500, '2025-03-01', 'Porto');

        // The same bookings in the bookings list can be ticked.
        $list = $this->client->request('GET', '/finance');
        self::assertResponseStatusCodeSame(200);
        self::assertGreaterThan(0, $list->filter('input[name="ids[]"]')->count(), 'The bookings list offers no checkboxes.');

        $statement = $this->client->request('GET', self::PAGE . '?' . http_build_query(['year' => '2025', 'areas' => self::ids($club)]));
        $links = $statement->filter('main a[href*="/finance/statement/bookings"]');
        self::assertGreaterThan(0, $links->count(), 'The statement links no number to its bookings.');
        foreach ($links->each(static fn(Crawler $link): string => (string) $link->attr('href')) as $href) {
            $page = $this->client->request('GET', $href);
            self::assertResponseStatusCodeSame(200);
            self::assertGreaterThan(0, $page->filter('main tbody tr')->count(), $href . ' lists no booking.');
            self::assertCount(0, $page->filter('input[name="ids[]"], [data-list-select-target="head"], form[data-bulk-bar]'), $href . ' offers a selection.');
        }
    }

    #[Test]
    public function EUR_09_AccountsOnThePage(): void
    {
        $club = self::area();
        $giro = self::storeAccount(openingCents: 10000, openedOn: '2024-01-01');
        $cash = self::storeAccount('Barkasse', $club, AccountKinds::CASH, 500, '2024-01-01');
        $fees = self::storeCategory('Beiträge Test', CategoryKind::Income, 50);
        $stage = self::storeCategory('Bühne Test', CategoryKind::Expense, 51);
        self::storeBooking($giro, 1000, '2024-06-01', parts: [[$club, $fees, 1000]]);
        self::storeBooking($giro, 5000, '2025-03-01', parts: [[$club, $fees, 5000]]);
        self::storeBooking($giro, -2000, '2025-04-01', parts: [[$club, $stage, -2000]]);
        self::storeBooking($cash, -200, '2025-05-01', parts: [[$club, $stage, -200]]);
        $from = self::storeBooking($giro, -3000, '2025-06-01');
        $to = self::storeBooking($cash, 3000, '2025-06-01');
        self::actAs();
        self::service(BookingService::class)->markTransfer((int) $from->getId(), (int) $to->getId());
        $reader = self::principal('member:1', [FinanceModule::READ], $club);

        $page = $this->statement($reader, ['year' => '2025'], $club);
        self::assertResponseStatusCodeSame(200);
        $tables = $page->filter('main table')->reduce(static fn(Crawler $table): bool => str_contains($table->filter('thead')->text(''), 'Anfangsbestand'));
        self::assertCount(1, $tables, 'The page has not exactly one table of the accounts.');
        $columns = $tables->filter('thead th')->each(static fn(Crawler $cell): string => trim($cell->text()));
        self::assertSame(['Konto', 'Anfangsbestand', 'Einnahmen', 'Ausgaben', 'Umbuchungen', 'Endbestand'], $columns);
        $rows = $tables->filter('tbody tr')->each(static function (Crawler $row): array {
            $cells = $row->filter('td, th')->each(static fn(Crawler $cell): string => trim(str_replace("\u{2212}", '-', $cell->text())));
            self::assertCount(6, $cells, 'An account row has not six cells.');

            return [$cells[0], ...array_map(static fn(string $cell): int => Euro::parse($cell)->cents, array_slice($cells, 1))];
        });
        self::assertSame([
            ['Barkasse', 500, 0, -200, 3000, 3300],
            ['Girokonto', 11000, 5000, -2000, -3000, 11000],
        ], $rows);
    }

    /** @param array<string, string> $period */
    private function statement(TestPrincipal $principal, array $period, Area ...$areas): Crawler
    {
        return $this->requestAs($principal, self::PAGE . '?' . http_build_query($period + ['areas' => self::ids(...$areas)]));
    }

    /** @return list<int> the ids of the areas, ascending */
    private static function ids(Area ...$areas): array
    {
        $ids = array_map(static fn(Area $area): int => (int) $area->getId(), $areas);
        sort($ids);

        return $ids;
    }

    /** The refs of these categories, as they name a number of the page. */
    private static function key(Category ...$categories): string
    {
        $refs = array_map(static fn(Category $category): string => 'c' . $category->getId(), $categories);
        sort($refs);

        return implode(',', $refs);
    }

    /**
     * The numbers of the page that link to their bookings, by the refs they name.
     *
     * @return array<string, list<int>> sorted refs joined by "," => cents of each link with them
     */
    private static function numbers(Crawler $page): array
    {
        $numbers = [];
        foreach ($page->filter('main a[href*="/finance/statement/bookings"]')->each(static fn(Crawler $link): Crawler => $link) as $link) {
            $url = parse_url((string) $link->attr('href'));
            self::assertIsArray($url);
            parse_str($url['query'] ?? '', $query);
            $refs = (array) ($query['lines'] ?? []);
            sort($refs);
            $text = str_replace("\u{2212}", '-', $link->text());
            $numbers[implode(',', $refs)][] = Euro::parse($text)->cents;
        }

        return $numbers;
    }

    /** @param array<string, list<int>> $numbers */
    private static function number(array $numbers, Category ...$categories): int
    {
        $key = self::key(...$categories);
        self::assertArrayHasKey($key, $numbers, sprintf('No number of the page links to the bookings of "%s".', $key));
        self::assertCount(1, array_unique($numbers[$key]), sprintf('The numbers of "%s" differ.', $key));

        return $numbers[$key][0];
    }
}
