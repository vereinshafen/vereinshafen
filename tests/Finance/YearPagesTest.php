<?php

namespace Vereinshafen\Core\Tests\Finance;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Account\BalanceService;

final class YearPagesTest extends FinanceTestCase
{
    private const string YEARS = '/finance/years';

    #[Test]
    public function FIN_12_ClosesAYear(): void
    {
        $account = self::storeAccount(openedOn: '2024-01-01');
        $category = self::storeCategory('Bootspflege');
        $booking = self::storeBooking($account, -5000, '2025-02-01');
        self::storeReceipt($booking);
        self::storeBooking($account, -7000, '2025-12-31');
        self::storeBooking($account, -900, '2024-05-01', parts: [[self::area(), $category, -900]]);
        // The current year is not over.
        self::storeBooking($account, -100, self::openDay()->format('Y-m-d'));
        $bookingPage = '/finance/bookings/' . $booking->getId();
        $tools = ['edit' => 1, 'split' => 1, 'mark' => 1];
        self::assertSame($tools, self::tools($this->client->request('GET', $bookingPage)));

        $page = $this->client->request('GET', self::YEARS);
        self::assertResponseStatusCodeSame(200);
        self::assertSame(
            array_map(strval(...), range((int) self::openDay()->format('Y') - 1, 2024, -1)),
            $page->filter('[data-year]')->each(static fn(Crawler $row): string => (string) $row->attr('data-year'))
        );
        self::assertSame(['2025', '2', '1'], self::numbers(2025, $page));
        self::assertSame(['2024', '0', '1'], self::numbers(2024, $page));
        self::assertCount(1, $page->filter('[data-year="2025"] [data-bs-target="#close-2025"]'));

        $this->client->submit($page->filter('#close-2025 form')->form());
        self::assertResponseRedirects(self::YEARS, 303);
        $page = $this->client->followRedirect();
        self::assertStringContainsString(
            sprintf('abgeschlossen am %s von %s', BalanceService::today()->format('d.m.Y'), AdminFixture::USERNAME),
            $page->filter('[data-year="2025"]')->text()
        );
        self::assertCount(0, $page->filter('#close-2025, [data-bs-target="#close-2025"]'));
        self::assertCount(1, $page->filter('#close-2024'), 'Another year was closed as well.');

        $page = $this->client->request('GET', $bookingPage);
        self::assertResponseStatusCodeSame(200);
        self::assertStringContainsString('Das Jahr 2025 ist abgeschlossen.', $page->filter('[data-year-closed]')->text());
        self::assertSame(array_fill_keys(array_keys($tools), 0), self::tools($page));
    }

    /** @return list<string> year, bookings without category, bookings without receipt */
    private static function numbers(int $year, Crawler $page): array
    {
        return array_slice($page->filter(sprintf('[data-year="%d"]', $year))->children()->each(static fn(Crawler $cell): string => $cell->text()), 0, 3);
    }

    /** @return array<string, int> how often the page of a booking offers each way to change it */
    private static function tools(Crawler $page): array
    {
        return [
            'edit' => $page->filter('a[href$="/edit"]')->count(),
            'split' => $page->filter('form[action$="/split"]')->count(),
            'mark' => $page->filter('form[action$="/transfer"]')->count(),
        ];
    }
}
