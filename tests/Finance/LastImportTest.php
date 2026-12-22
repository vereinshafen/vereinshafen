<?php

namespace Vereinshafen\Core\Tests\Finance;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Account\AccountKind;

final class LastImportTest extends FinanceTestCase
{
    /**
     * Rights, area (null: all areas), texts in the line, texts not in it, account of the
     * import link ('' without account, null: no link).
     *
     * @return iterable<string, array{list<string>, ?string, list<string>, list<string>, ?string}>
     */
    public static function cases(): iterable
    {
        yield 'all areas' => [['finance.read', 'finance.book'], null, ['14.12.2026', 'Onlinekasse', '2 neue Buchungen'], ['Giro Nord'], 'Onlinekasse'];
        yield 'one area' => [['finance.read', 'finance.book'], 'Verein', ['10.12.2026', 'Giro Nord', '1 neue Buchung'], ['Onlinekasse', '14.12.2026'], 'Giro Nord'];
        yield 'area without import' => [['finance.read', 'finance.book'], 'Wintermarkt', ['Noch kein Import'], ['Giro Nord', 'Onlinekasse'], ''];
        yield 'reader only' => [['finance.read'], 'Verein', ['10.12.2026', 'Giro Nord', '1 neue Buchung'], ['Onlinekasse'], null];
    }

    /**
     * @param list<string> $rights
     * @param list<string> $contains
     * @param list<string> $missing
     */
    #[Test]
    #[DataProvider('cases')]
    public function IMP_13_BookingsPageNamesLastImport(array $rights, ?string $area, array $contains, array $missing, ?string $linkAccount): void
    {
        $accounts = self::storeImports();
        $principal = $area === null ? self::principal('member:1', $rights) : self::principal('member:1', $rights, self::area($area));

        $page = $this->requestAs($principal, '/finance');
        self::assertResponseStatusCodeSame(200);
        $line = $page->filter('#last-import');
        self::assertCount(1, $line, 'The bookings page does not name the last import once.');
        foreach ($contains as $text) {
            self::assertMatchesRegularExpression('/(?<!\d)' . preg_quote($text, '/') . '/', $line->text());
        }
        foreach ($missing as $text) {
            self::assertStringNotContainsString($text, $line->text());
        }

        $links = $page->filterXPath('//*[@id="last-import"]/parent::*//a')
            ->reduce(static fn(Crawler $link): bool => trim($link->text()) === 'Importieren' && parse_url((string) $link->attr('href'), PHP_URL_PATH) === '/finance/import');
        if ($linkAccount === null) {
            self::assertCount(0, $links, 'A reader without the right to book is offered an import.');

            return;
        }
        self::assertCount(1, $links, 'The last import does not lead to a new import.');
        parse_str((string) parse_url((string) $links->attr('href'), PHP_URL_QUERY), $query);
        if ($linkAccount === '') {
            self::assertArrayNotHasKey('account', $query);
        } else {
            self::assertSame((string) $accounts[$linkAccount]->getId(), $query['account'] ?? null);
        }
    }

    #[Test]
    public function IMP_13_NoDashboardCard(): void
    {
        self::storeImports();

        $page = $this->client->request('GET', '/');
        self::assertResponseStatusCodeSame(200);
        self::assertCount(0, $page->filter('#dashboard-last-import'));
        self::assertStringNotContainsString('Letzter Import', $page->filter('[data-dashboard="cards"]')->text(''));
        self::assertCount(0, $page->filter('[data-widget*="import"]'));

        $page = $this->client->request('GET', '/?edit=1');
        self::assertResponseStatusCodeSame(200);
        self::assertGreaterThan(0, $page->filter('[data-widget]')->count(), 'The editing view shows no widgets.');
        self::assertCount(0, $page->filter('#dashboard-last-import'));
        $offered = $page->filter('select[name="widget"] option')->each(static fn(Crawler $option): string => $option->text());
        foreach ($offered as $label) {
            self::assertStringNotContainsString('Import', $label);
        }
    }

    /**
     * Giro Nord (area Verein) imported one booking on 10.12.2026, Onlinekasse
     * (area Sommerfest) two on 14.12.2026.
     *
     * @return array<string, Account>
     */
    private static function storeImports(): array
    {
        $giro = self::storeAccount('Giro Nord');
        $earlier = self::storeIntake($giro);
        self::storeImportedBooking($giro, 'ref:A1', intake: $earlier);
        $paypal = self::storeAccount('Onlinekasse', self::area('Sommerfest'), AccountKind::Paypal);
        $later = self::storeIntake($paypal);
        self::storeImportedBooking($paypal, 'ref:B1', intake: $later);
        self::storeImportedBooking($paypal, 'ref:B2', intake: $later);
        foreach ([[$earlier->getId(), '2026-12-10 10:00:00'], [$later->getId(), '2026-12-14 10:00:00']] as [$id, $at]) {
            self::connection()->update('finance__intake', ['created_at' => new DateTimeImmutable($at, new DateTimeZone('UTC'))], ['id' => $id], ['created_at' => Types::DATETIME_IMMUTABLE]);
        }

        return ['Giro Nord' => $giro, 'Onlinekasse' => $paypal];
    }
}
