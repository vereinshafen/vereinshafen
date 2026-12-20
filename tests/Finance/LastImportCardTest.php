<?php

namespace Vereinshafen\Core\Tests\Finance;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Types\Types;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Account\AccountKind;

final class LastImportCardTest extends FinanceTestCase
{
    private const string CARD = '[data-dashboard="cards"] #dashboard-last-import';

    #[Test]
    public function IMP_13_LastImportCard(): void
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

        // All areas: the latest import of all accounts.
        $card = self::card($this->client->request('GET', '/'));
        self::assertMatchesRegularExpression('/(?<!\d)2 neue Buchungen/', $card->text());
        self::assertStringContainsString('Onlinekasse', $card->text());
        self::assertStringContainsString('14.12.2026', $card->text());
        self::assertLeadsToImport($card);

        // Only the accounts the principal may read.
        $card = self::card($this->requestAs(self::principal('member:1', ['finance.read'], self::area()), '/'));
        self::assertMatchesRegularExpression('/(?<!\d)1 neue Buchung/', $card->text());
        self::assertStringContainsString('Giro Nord', $card->text());
        self::assertStringContainsString('10.12.2026', $card->text());
        self::assertStringNotContainsString('Onlinekasse', $card->text());

        $card = self::card($this->requestAs(self::principal('member:2', ['finance.read'], self::area('Wintermarkt')), '/'));
        self::assertStringContainsString('Noch kein Import', $card->text());
        self::assertLeadsToImport($card);

        $page = $this->requestAs(self::principal('member:3', ['finance.configure']), '/');
        self::assertResponseStatusCodeSame(200);
        self::assertCount(0, $page->filter('#dashboard-last-import'));
    }

    private static function card(Crawler $page): Crawler
    {
        self::assertResponseStatusCodeSame(200);
        $card = $page->filter(self::CARD);
        self::assertCount(1, $card, 'The dashboard does not show the card of the last import once.');

        return $card;
    }

    private static function assertLeadsToImport(Crawler $card): void
    {
        $links = $card->filter('a')->reduce(static fn(Crawler $link): bool => parse_url((string) $link->attr('href'), PHP_URL_PATH) === '/finance/import');
        self::assertGreaterThan(0, $links->count(), 'The card does not lead to a new import.');
    }
}
