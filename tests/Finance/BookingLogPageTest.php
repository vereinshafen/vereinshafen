<?php

namespace Vereinshafen\Core\Tests\Finance;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Booking\BookingInput;
use Vereinshafen\Finance\Booking\BookingService;
use Vereinshafen\Finance\Booking\PartInput;
use Vereinshafen\Finance\Category\Category;
use Vereinshafen\Finance\Category\CategoryService;
use Vereinshafen\Finance\Log\LogEntry;

final class BookingLogPageTest extends FinanceTestCase
{
    #[Test]
    public function FIN_13_ShownOnThePage(): void
    {
        self::actAs();
        $account = (int) self::storeAccount()->getId();
        $category = (int) self::storeCategory('Bootspflege')->getId();
        $bookings = self::service(BookingService::class);
        $day = new DateTimeImmutable('2025-03-01');
        $id = (int) $bookings->create(new BookingInput($account, $day, -5000, '', 'Lack'))->getId();
        $bookings->update($id, new BookingInput($account, $day, -5000, '', 'Antifouling'));
        $bookings->split($id, [new PartInput((int) self::area()->getId(), $category, -5000)]);
        self::service(CategoryService::class)->update(self::stored(Category::class, ['id' => $category]), 'Schiffspflege', 50, null);
        $times = array_map(
            static fn(LogEntry $entry): string => $entry->getAt()->setTimezone(new DateTimeZone('Europe/Berlin'))->format('d.m.Y H:i'),
            self::logEntries()
        );
        self::assertCount(3, $times);

        self::assertSame([
            [$times[2], AdminFixture::USERNAME, 'Kategorie', '–', 'Bootspflege'],
            [$times[1], AdminFixture::USERNAME, 'Verwendungszweck', 'Lack', 'Antifouling'],
            [$times[0], AdminFixture::USERNAME, 'Buchung', '–', 'Angelegt'],
        ], self::logRows($this->client->request('GET', '/finance/bookings/' . $id)));
    }

    #[Test]
    public function FIN_13_HiddenPartnerStaysHidden(): void
    {
        $festival = self::area('Sommerfest');
        $id = (int) self::storeBooking(self::storeAccount('Festkasse', $festival), -7000, purpose: 'Einzahlung Kasse')->getId();
        $partner = (int) self::storeBooking(self::storeAccount('Giro Nord'), 7000, purpose: 'Geheime Gegenbuchung')->getId();
        self::actAs();
        self::service(BookingService::class)->markTransfer($id, $partner);
        $reader = self::principal('member:1', ['finance.read'], $festival);

        $seen = self::partnerShown($this->client->request('GET', '/finance/bookings/' . $id));
        self::assertStringContainsString('Giro Nord', $seen);
        self::assertStringContainsString('Geheime Gegenbuchung', $seen);

        $page = $this->requestAs($reader, '/finance/bookings/' . $id);
        self::assertSame('Buchung in einem Bereich, den du nicht einsehen darfst', self::partnerShown($page));
        foreach (['Giro Nord', 'Geheime Gegenbuchung'] as $text) {
            self::assertStringNotContainsString($text, $page->filter('#content')->text());
        }
    }

    /** The new value in the only row of the log about the other side of the transfer. */
    private static function partnerShown(Crawler $page): string
    {
        $rows = array_values(array_filter(self::logRows($page), static fn(array $row): bool => $row[2] === 'Gegenbuchung'));
        self::assertCount(1, $rows, 'The log does not show the other side once.');

        return $rows[0][4];
    }

    /** @return list<list<string>> time, account, field, old and new value of each row */
    private static function logRows(Crawler $page): array
    {
        self::assertResponseStatusCodeSame(200);

        return $page->filter('[data-log-row]')->each(static fn(Crawler $row): array => $row->children()->each(static fn(Crawler $cell): string => $cell->text()));
    }
}
