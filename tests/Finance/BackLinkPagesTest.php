<?php

namespace Vereinshafen\Core\Tests\Finance;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Tests\Support\BackLinks;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Category\CategoryKind;

final class BackLinkPagesTest extends FinanceTestCase
{
    use BackLinks;

    /**
     * @return iterable<string, array{Closure(self): array{Crawler, string}, string, bool}>
     *                                                                                      opens the page and returns it with the address the back link leads to; the name of the link ('': the title of the booking page it leads to); whether the page is a form with an "Abbrechen" link to the same address
     */
    public static function pages(): iterable
    {
        $booking = static fn(): int => (int) self::storeBooking(self::storeAccount(), -4500, purpose: 'Plakate Wintermarkt', counterparty: 'Druckerei Blattwerk')->getId();

        yield 'booking detail > Buchungen' => [static fn(self $test): array => [$test->open(sprintf('/finance/bookings/%d', $booking())), '/finance'], 'Buchungen', false];
        yield 'new booking > Buchungen' => [static function (self $test): array {
            self::storeAccount();

            return [$test->open('/finance/bookings/new'), '/finance'];
        }, 'Buchungen', true];
        yield 'edit booking > the booking' => [static function (self $test) use ($booking): array {
            $id = $booking();

            return [$test->open(sprintf('/finance/bookings/%d/edit', $id)), sprintf('/finance/bookings/%d', $id)];
        }, '', true];
        yield 'area transfer > Buchungen' => [static function (self $test): array {
            self::area();
            self::area('Sommerfest');

            return [$test->open('/finance/area-transfers/new'), '/finance'];
        }, 'Buchungen', true];
        yield 'account form > Konten' => [static fn(self $test): array => [$test->open('/finance/accounts/new'), '/finance/accounts'], 'Konten', true];
        yield 'category form > Kategorien' => [static fn(self $test): array => [$test->open('/finance/categories/new'), '/finance/categories'], 'Kategorien', true];
        yield 'import preview > Import' => [static fn(self $test): array => [$test->importPreview(), '/finance/import'], 'Import', false];
        yield 'statement bookings > Auswertung' => [static function (self $test): array {
            $club = self::area();
            $fees = self::storeCategory('Beiträge Test', CategoryKind::Income);
            self::storeBooking(self::storeAccount(), 5000, '2025-03-01', parts: [[$club, $fees, 5000]]);
            $statement = '/finance/statement?' . http_build_query(['from' => '2025-03-01', 'to' => '2025-06-30', 'areas' => [(int) $club->getId()]]);
            $number = $test->open($statement)->filter('main a[href*="/finance/statement/bookings"]');
            self::assertGreaterThan(0, $number->count(), 'The statement links no number to its bookings.');
            $page = $test->client->click($number->first()->link());
            self::assertResponseStatusCodeSame(200);

            return [$page, $statement];
        }, 'Auswertung', false];
    }

    /** @param Closure(self): array{Crawler, string} $open */
    #[Test]
    #[DataProvider('pages')]
    public function UI_10_FinancePagesLinkBack(Closure $open, string $label, bool $form): void
    {
        [$page, $back] = $open($this);

        $link = $page->filter('.page-header .page-pretitle a');
        self::assertCount(1, $link, 'The page header does not show exactly one back link above the title.');
        $href = (string) $link->attr('href');
        // The order of the query does not count.
        self::assertSame(self::address($back), self::address($href), 'The back link leads elsewhere.');
        if ($label === '') {
            $label = trim((string) preg_replace('/\s+/u', ' ', $link->text()));
            self::assertNotSame('', $label, 'The back link has no name.');
            self::assertStringContainsString($label, $this->client->request('GET', $back)->filter('h1')->first()->text(), 'The back link is not named as the booking page is titled.');
        }
        self::assertBackLink($page, $href, $label);
        if ($form) {
            self::assertCancelLeadsTo($page, $back);
        }
    }

    private function open(string $path): Crawler
    {
        $page = $this->client->request('GET', $path);
        self::assertResponseStatusCodeSame(200);

        return $page;
    }

    /** Uploads a bank report for a new account and follows to its preview. */
    private function importPreview(): Crawler
    {
        $account = self::storeAccount(identifier: 'DE89370400440532013000');
        $content = file_get_contents(self::zipOf(['umsaetze.xml' => self::importFixtureContent('camt052-v08-synthetic.xml')]));
        self::assertIsString($content);

        $form = $this->open('/finance/import?account=' . $account->getId())->filter('form')->reduce(static fn(Crawler $form): bool => $form->filter('input[type="file"]')->count() === 1);
        self::assertCount(1, $form, 'The page has not exactly one form with a file field.');
        $field = (string) $form->filter('input[type="file"]')->attr('name');
        $form = $form->form();
        $upload = self::upload('umsaetze.zip', $content);
        parse_str(rawurlencode($field) . '=0', $files);
        array_walk_recursive($files, static function (mixed &$value) use ($upload): void {
            $value = $upload;
        });
        $this->client->request($form->getMethod(), $form->getUri(), $form->getPhpValues(), $files);
        self::assertResponseStatusCodeSame(303);
        $page = $this->client->followRedirect();
        self::assertResponseStatusCodeSame(200);

        return $page;
    }

    /**
     * The path and the query of an address, the order of the query not counting.
     *
     * @return array{string, array<array-key, mixed>}
     */
    private static function address(string $href): array
    {
        $url = parse_url($href);
        self::assertIsArray($url);
        parse_str($url['query'] ?? '', $query);
        ksort($query);

        return [$url['path'] ?? '', $query];
    }
}
