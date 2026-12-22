<?php

namespace Vereinshafen\Core\Tests\Finance;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Core\Tests\Support\TestPrincipal;
use Vereinshafen\Finance\Account\BalanceService;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Booking\BookingKind;
use Vereinshafen\Finance\Category\CategoryKind;

final class FinanceWidgetsTest extends FinanceTestCase
{
    private const string LATEST = '[data-dashboard="boxes"] #dashboard-latest-bookings';
    private const string YEAR = '[data-dashboard="cards"] #dashboard-year-figures';

    #[Test]
    public function FIN_19_LatestBookings(): void
    {
        $festival = self::area('Sommerfest');
        $giro = self::storeAccount('Giro Nord');
        $festivalCash = self::storeAccount('Festkasse', $festival);
        $reader = self::principal('member:1', ['finance.read'], self::area());

        $this->addWidget($reader, 'finance.latest_bookings');
        $box = $this->requestAs($reader, '/')->filter(self::LATEST);
        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $box, 'The added box of the latest bookings is not shown once.');
        self::assertStringContainsString('Noch keine Buchungen', $box->text());

        $year = BalanceService::today()->format('Y');
        $oldest = self::storeBooking($giro, 1111, $year . '-01-10', 'Älteste Buchung', 'Olga Sechst');
        $eleventh = self::storeBooking($giro, 2222, $year . '-01-11', 'Beitrag Anton', 'Anton Elf');
        $twelfth = self::storeBooking($giro, -3333, $year . '-01-12', 'Bootslack', 'Farbenhaus Zwölf');
        $sameDayFirst = self::storeBooking($giro, 4444, $year . '-01-13', 'Spende Bertha', 'Bertha Früh');
        $sameDayLast = self::storeBooking($giro, 5555, $year . '-01-13', 'Kontoführung Januar');
        $newest = self::storeBooking($giro, -6666, $year . '-01-14', 'Hafengebühr', 'Hafenamt Vierzehn');
        self::storeBooking($festivalCash, 7777, $year . '-01-20', 'Festeinnahme', 'Fremdes Fest');

        $box = $this->requestAs($reader, '/')->filter(self::LATEST);
        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $box);
        $expected = [$newest, $sameDayLast, $sameDayFirst, $twelfth, $eleventh];
        self::assertSame(
            array_map(static fn(Booking $booking): string => '/finance/bookings/' . $booking->getId(), $expected),
            self::bookingLinks($box),
            'The box does not link the five newest readable bookings, newest first.',
        );
        foreach ([
            ['14.01.' . $year, 'Hafenamt Vierzehn', '66,66'],
            ['13.01.' . $year, 'Kontoführung Januar', '55,55'],
            ['13.01.' . $year, 'Bertha Früh', '44,44'],
            ['12.01.' . $year, 'Farbenhaus Zwölf', '33,33'],
            ['11.01.' . $year, 'Anton Elf', '22,22'],
        ] as $texts) {
            foreach ($texts as $text) {
                self::assertStringContainsString($text, $box->text());
            }
        }
        foreach (['Olga Sechst', '11,11', 'Fremdes Fest', '77,77'] as $missing) {
            self::assertStringNotContainsString($missing, $box->text());
        }
        self::assertNotContains('/finance/bookings/' . $oldest->getId(), self::bookingLinks($box));
    }

    #[Test]
    public function FIN_19_OnlyAddedAndWithRight(): void
    {
        self::storeBooking(self::storeAccount('Giro Nord'), 2500, BalanceService::today()->format('Y') . '-01-05', 'Beitrag', 'Anton Elf');
        $this->assertOnlyAddedAndWithRight('finance.latest_bookings', 'Letzte Buchungen', '#dashboard-latest-bookings');
    }

    #[Test]
    public function FIN_20_YearFigures(): void
    {
        [$club, $youth, $festival] = [self::area(), self::area('Jugend'), self::area('Sommerfest')];
        $giro = self::storeAccount('Giro Nord');
        $youthCash = self::storeAccount('Jugendkasse', $youth);
        $festivalCash = self::storeAccount('Festkasse', $festival);
        $fees = self::storeCategory('Beiträge Test', CategoryKind::Income, 50);
        $harbour = self::storeCategory('Hafen Test', CategoryKind::Expense, 51);
        $year = (int) BalanceService::today()->format('Y');
        $day = BalanceService::today()->format('Y-m-d');

        // Counted, as on the statement (an uncategorised booking included): income 1.305,00, expenses 480,00, surplus 825,00.
        self::storeBooking($giro, 100000, $year . '-01-02', parts: [[$club, $fees, 100000]]);
        self::storeBooking($youthCash, 25000, $day, parts: [[$youth, $fees, 25000]]);
        self::storeBooking($giro, -48000, $year . '-01-03', parts: [[$club, $harbour, -48000]]);
        self::storeBooking($giro, 5500, $year . '-01-05', 'Ohne Kategorie');
        // Not counted.
        self::storeBooking($giro, 99900, ($year - 1) . '-12-31', parts: [[$club, $fees, 99900]]);
        self::storeBooking($giro, 30000, $year . '-01-04', 'Umbuchung', kind: BookingKind::Transfer);
        self::storeBooking($festivalCash, 400000, $year . '-01-06', parts: [[$festival, $fees, 400000]]);
        $reader = self::principal('member:1', ['finance.read'], $club, $youth);

        $this->addWidget($reader, 'finance.year_figures');
        $card = $this->requestAs($reader, '/')->filter(self::YEAR);
        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $card, 'The added card of the year is not shown once.');
        foreach (['1.305,00', '480,00', '825,00'] as $figure) {
            self::assertStringContainsString($figure, $card->text(), 'The card does not show the figures of the statement.');
        }

        $links = $card->filter('a[href^="/finance/statement"]');
        self::assertCount(1, $links, 'The card does not link to the statement once.');
        $href = (string) $links->attr('href');
        $url = parse_url($href);
        self::assertIsArray($url);
        self::assertSame('/finance/statement', $url['path'] ?? null);
        parse_str($url['query'] ?? '', $query);
        self::assertSame((string) $year, $query['year'] ?? null);
        $areas = array_map(intval(...), (array) ($query['areas'] ?? []));
        sort($areas);
        self::assertSame(self::ids($club, $youth), $areas, 'The link does not choose exactly the readable areas.');

        $statement = $this->requestAs($reader, $href)->filter('main');
        self::assertResponseStatusCodeSame(200);
        foreach (['1.305,00', '480,00', '825,00'] as $figure) {
            self::assertStringContainsString($figure, $statement->text(), 'The statement the card leads to shows other figures.');
        }
    }

    #[Test]
    public function FIN_20_OnlyAddedAndWithRight(): void
    {
        $this->assertOnlyAddedAndWithRight('finance.year_figures', 'Einnahmen und Ausgaben im Jahr', '#dashboard-year-figures');
    }

    /** Not shown before it is added, offered with the label to a reader and shown after adding, neither offered nor shown without the right. */
    private function assertOnlyAddedAndWithRight(string $key, string $label, string $id): void
    {
        $reader = self::principal('member:1', ['finance.read']);
        $without = self::principal('member:2', ['finance.configure']);

        $page = $this->requestAs($reader, '/');
        self::assertResponseStatusCodeSame(200);
        self::assertCount(0, $page->filter($id), 'The widget is shown before it is added.');
        $offered = $this->requestAs($reader, '/?edit=1')->filter(sprintf('select[name="widget"] option[value="%s"]', $key));
        self::assertCount(1, $offered, 'The widget is not offered to a reader.');
        self::assertSame($label, trim($offered->text()));
        $this->addWidget($reader, $key);
        self::assertCount(1, $this->requestAs($reader, '/')->filter($id), 'The added widget is not shown.');

        $editing = $this->requestAs($without, '/?edit=1');
        self::assertResponseStatusCodeSame(200);
        self::assertCount(0, $editing->filter(sprintf('select[name="widget"] option[value="%s"]', $key)), 'The widget is offered without the right.');
        self::assertCount(0, $editing->filter($id), 'The widget is shown without the right.');
        self::assertCount(0, $this->requestAs($without, '/')->filter($id), 'The widget is shown without the right.');
    }

    /** Adds the widget in the editing view of the dashboard as this account. */
    private function addWidget(TestPrincipal $principal, string $key): void
    {
        $editing = $this->requestAs($principal, '/?edit=1');
        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $editing->filter(sprintf('select[name="widget"] option[value="%s"]', $key)), sprintf('"%s" is not offered.', $key));
        $form = $editing->filter('form[action$="/dashboard/widgets/add"]')->form();
        $principal->during($this->client, fn() => $this->client->submit($form, ['widget' => $key]));
        self::assertResponseRedirects('/?edit=1');
    }

    /** @return list<string> the paths of the links to single bookings, in their order */
    private static function bookingLinks(Crawler $box): array
    {
        $paths = array_map(static fn(string $href): string => (string) parse_url($href, PHP_URL_PATH), $box->filter('a')->extract(['href']));

        return array_values(array_filter($paths, static fn(string $path): bool => preg_match('#^/finance/bookings/\d+$#', $path) === 1));
    }

    /** @return list<int> the ids of the areas, ascending */
    private static function ids(Area ...$areas): array
    {
        $ids = array_map(static fn(Area $area): int => (int) $area->getId(), $areas);
        sort($ids);

        return $ids;
    }
}
