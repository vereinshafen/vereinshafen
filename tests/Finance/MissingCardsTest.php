<?php

namespace Vereinshafen\Core\Tests\Finance;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Booking\BookingService;
use Vereinshafen\Finance\Booking\PartInput;

final class MissingCardsTest extends FinanceTestCase
{
    #[Test]
    public function FIN_17_NumbersAndLinks(): void
    {
        $area = self::area();
        $giro = self::storeAccount();
        $category = self::storeCategory('Bootspflege');
        $first = self::storeBooking($giro, -5000, '2025-03-01', 'Lackierung');
        $second = self::storeBooking($giro, 6000, '2025-02-01', 'Spende');
        self::storeReceipt($first);
        self::storeReceipt($second);
        $bare = self::storeBooking($giro, -900, '2025-01-15', 'Antifouling', parts: [[$area, $category, -900]]);

        $this->assertCard('#dashboard-no-category', '2 Buchungen ohne Kategorie', ['Lackierung', 'Spende']);
        $this->assertCard('#dashboard-no-receipt', '1 Buchung ohne Beleg', ['Antifouling']);

        self::actAs();
        self::service(BookingService::class)->split((int) $first->getId(), [new PartInput((int) $area->getId(), (int) $category->getId(), -5000)]);
        self::storeReceipt($bare);
        $this->assertCard('#dashboard-no-category', '1 Buchung ohne Kategorie', ['Spende']);
        $this->assertCard('#dashboard-no-receipt', 'Keine Buchung ohne Beleg', []);
    }

    #[Test]
    public function UI_05_CardsFollowTheRight(): void
    {
        $festival = self::area('Sommerfest');
        $giro = self::storeAccount();
        self::storeBooking($giro, -5000);
        self::storeBooking($giro, 6000);
        self::storeBooking(self::storeAccount('Festkasse', $festival), 4500);

        $page = $this->requestAs(self::principal('member:1', ['finance.configure']), '/');
        self::assertResponseStatusCodeSame(200);
        self::assertCount(0, $page->filter('#dashboard-no-category, #dashboard-no-receipt'));

        $page = $this->requestAs(self::principal('member:2', ['finance.read'], $festival), '/');
        self::assertStringContainsString('1 Buchung ohne Kategorie', self::card('#dashboard-no-category', $page)->text());
        self::assertStringContainsString('1 Buchung ohne Beleg', self::card('#dashboard-no-receipt', $page)->text());
    }

    /** @param list<string> $purposes the bookings in the list the card leads to */
    private function assertCard(string $id, string $headline, array $purposes): void
    {
        $card = self::card($id, $this->client->request('GET', '/'));
        // The number must not be the end of a longer one.
        self::assertMatchesRegularExpression('/(?<!\d)' . $headline . '/', $card->text());
        $list = $this->client->click($card->selectLink('Buchungen ansehen')->link());
        self::assertResponseStatusCodeSame(200);
        self::assertRows($purposes, $list);
    }

    private static function card(string $id, Crawler $page): Crawler
    {
        self::assertResponseStatusCodeSame(200);
        $card = $page->filter('[data-dashboard="cards"] ' . $id);
        self::assertCount(1, $card, sprintf('The dashboard does not show the card "%s" once.', $id));

        return $card;
    }
}
