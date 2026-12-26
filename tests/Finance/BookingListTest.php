<?php

namespace Vereinshafen\Core\Tests\Finance;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Vereinshafen\Core\Security\Admin;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Account\AccountKinds;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Booking\BookingKind;
use Vereinshafen\Finance\Booking\BookingPart;
use Vereinshafen\Finance\Category\CategoryKind;

final class BookingListTest extends FinanceTestCase
{
    use InteractsWithLiveComponents;

    #[Test]
    public function FIN_02_ListOfBookings(): void
    {
        $club = self::area();
        $festival = self::area('Sommerfest');
        $giro = self::storeAccount('Giro Nord', openedOn: '2024-01-01');
        $cash = self::storeAccount('Festkasse', $festival, AccountKinds::CASH);
        self::storeBooking($giro, -23800, '2025-04-01', 'Plakate drucken', 'Blattwerk', [[$festival, null, -17800], [$festival, null, -6000]]);
        self::storeBooking($giro, 6000, '2025-03-01', 'Mitgliedsbeitrag', 'Ole Tidemann');
        self::storeBooking($cash, 4500, '2025-02-01', 'Standgeld');
        self::storeBooking($giro, 30000, '2025-01-20', 'Einzahlung', kind: BookingKind::Transfer);
        self::storeBooking(null, 0, '2025-01-10', 'Startgeld Fest', parts: [[$club, null, -5000], [$festival, null, 5000]], kind: BookingKind::AreaTransfer);
        self::storeBooking($giro, -1200, '2024-06-01', 'Porto', 'Post');

        foreach ([
            [['Plakate', 'Mitgliedsbeitrag', 'Standgeld', 'Einzahlung', 'Startgeld', 'Porto'], []],
            [['Plakate'], ['q' => 'drucken']],
            [['Plakate'], ['q' => 'blattwerk']],
            [['Plakate', 'Einzahlung', 'Mitgliedsbeitrag', 'Porto', 'Standgeld', 'Startgeld'], ['sort' => 'party']],
            [['Startgeld', 'Standgeld', 'Porto', 'Mitgliedsbeitrag', 'Einzahlung', 'Plakate'], ['sort' => '-party']],
            [['Standgeld'], ['filters' => ['account' => (string) $cash->getId()]]],
            [['Plakate', 'Standgeld', 'Startgeld'], ['filters' => ['area' => (string) $festival->getId()]]],
            [['Porto'], ['filters' => ['year' => '2024']]],
            [['Einzahlung', 'Startgeld'], ['filters' => ['hint' => 'transfer']]],
        ] as [$purposes, $query]) {
            $page = $this->client->request('GET', '/finance', $query);
            self::assertResponseStatusCodeSame(200);
            self::assertRows($purposes, $page);
        }
    }

    #[Test]
    public function FIN_10_MissingReceiptOrCategory(): void
    {
        $club = self::area();
        $giro = self::storeAccount();
        $fees = self::storeCategory('Liegegeld', CategoryKind::Income);
        $upkeep = self::storeCategory('Bootspflege');
        $complete = self::storeBooking($giro, -900, '2025-07-01', 'Antifouling', parts: [[$club, $upkeep, -900]]);
        self::storeBooking($giro, 6000, '2025-06-01', 'Dauerlieger', parts: [[$club, $fees, 6000]]);
        self::storeBooking($giro, -4500, '2025-05-01', 'Lackierung', parts: [[$club, $upkeep, -4500]]);
        $donation = self::storeBooking($giro, 10000, '2025-04-01', 'Spende');
        $split = self::storeBooking($giro, -23800, '2025-03-01', 'Sammelrechnung', parts: [[$club, $upkeep, -17800], [$club, null, -6000]]);
        self::storeBooking($giro, 30000, '2025-02-01', 'Aufladung', kind: BookingKind::Transfer);
        self::storeBooking(null, 0, '2025-01-10', 'Startgeld', parts: [[$club, null, -5000], [self::area('Sommerfest'), null, 5000]], kind: BookingKind::AreaTransfer);
        foreach ([$complete, $donation, $split] as $booking) {
            self::storeReceipt($booking);
        }

        $page = $this->client->request('GET', '/finance');
        self::assertResponseStatusCodeSame(200);
        self::assertSame('Ohne Beleg', $page->filter('option[value="no_receipt"]')->text());
        self::assertSame('Ohne Kategorie', $page->filter('option[value="no_category"]')->text());
        foreach ([
            'Antifouling' => [],
            'Dauerlieger' => ['ohne Beleg'],
            'Lackierung' => ['ohne Beleg'],
            'Spende' => ['ohne Kategorie'],
            'Sammelrechnung' => ['ohne Kategorie'],
            'Aufladung' => [],
            'Startgeld' => [],
        ] as $purpose => $badges) {
            $shown = self::listRow($purpose, $page)->filter('.badge')->each(static fn(Crawler $badge): string => $badge->text());
            self::assertSame($badges, array_values(array_intersect($shown, ['ohne Beleg', 'ohne Kategorie'])), $purpose);
        }

        self::assertRows(['Dauerlieger', 'Lackierung'], $this->client->request('GET', '/finance', ['filters' => ['hint' => 'no_receipt']]));
        self::assertRows(['Spende', 'Sammelrechnung'], $this->client->request('GET', '/finance', ['filters' => ['hint' => 'no_category']]));
    }

    #[Test]
    public function FIN_22_MassChangeFromTheList(): void
    {
        $club = self::area();
        $giro = self::storeAccount();
        $upkeep = self::storeCategory('Bootspflege');
        $posters = self::storeBooking($giro, -2000, '2025-04-01', 'Plakate');
        $stamps = self::storeBooking($giro, -500, '2025-03-01', 'Porto');
        $split = self::storeBooking($giro, -4000, '2025-02-01', 'Sammelrechnung', parts: [[$club, null, -3000], [$club, null, -1000]]);
        $painted = self::storeBooking($giro, -900, '2025-01-15', 'Antifouling', parts: [[$club, $upkeep, -900]]);

        $list = $this->createLiveComponent('Core:DataList', ['list' => 'finance.bookings', 'filters' => ['hint' => 'no_category'], 'returnPath' => '/finance'], $this->client)
            ->actingAs(self::stored(Admin::class, ['email' => AdminFixture::EMAIL]), AdminFixture::FIREWALL);
        $list->set('selected', array_map(static fn(Booking $booking): string => (string) $booking->getId(), [$posters, $stamps, $split]));
        $list->call('selectAllHits');
        $rendered = $list->render()->crawler();
        $bar = $rendered->filter('form[data-bulk-bar]');
        self::assertCount(1, $bar, 'The list offers no bulk action.');

        $this->client->request('POST', (string) $bar->attr('action'), self::bulkValues($rendered, 'Werbung'));
        self::assertResponseStatusCodeSame(303);
        $page = $this->client->followRedirect();

        self::assertStringContainsString('2 Buchungen geändert.', $page->filter('.alert-success')->text(''));
        self::assertStringContainsString('1 nicht geändert: aufgeteilt 1', $page->filter('.alert-warning')->text(''));
        self::assertRows(['Sammelrechnung'], $page);
        self::assertSame(['Werbung'], self::categories($posters));
        self::assertSame(['Werbung'], self::categories($stamps));
        self::assertSame([null, null], self::categories($split));
        self::assertSame(['Bootspflege'], self::categories($painted), 'A booking outside the filter changed.');

        // Only the split booking is left in the filter now: everything ticked is left out.
        $again = $this->createLiveComponent('Core:DataList', ['list' => 'finance.bookings', 'filters' => ['hint' => 'no_category'], 'returnPath' => '/finance'], $this->client)
            ->actingAs(self::stored(Admin::class, ['email' => AdminFixture::EMAIL]), AdminFixture::FIREWALL);
        $again->set('selected', [(string) $split->getId()]);
        $again->call('selectAllHits');
        $rendered = $again->render()->crawler();
        $this->client->request('POST', (string) $rendered->filter('form[data-bulk-bar]')->attr('action'), self::bulkValues($rendered, 'Werbung'));
        self::assertResponseStatusCodeSame(303);
        $page = $this->client->followRedirect();
        self::assertStringContainsString('Keine Buchung geändert.', $page->filter('.alert-success')->text(''));
        self::assertStringContainsString('1 nicht geändert: aufgeteilt 1', $page->filter('.alert-warning')->text(''));
    }

    /** @return iterable<string, array{string, bool}> the booking, and whether it counts as without receipt */
    public static function receiptCases(): iterable
    {
        yield 'plain booking without receipt' => ['plain', true];
        yield 'with a receipt' => ['receipt', false];
        yield 'with the mark' => ['mark', false];
        yield 'one part in a category without receipts' => ['category', false];
        yield 'split, all parts in such categories' => ['split exempt', false];
        yield 'split, one part in such a category and one without category' => ['split uncategorised', true];
        yield 'split, one part in such a category and one in a normal one' => ['split normal', true];
        yield 'transfer' => ['transfer', false];
    }

    #[Test]
    #[DataProvider('receiptCases')]
    public function FIN_18_ExemptBookingsAreNotWithoutReceipt(string $case, bool $listed): void
    {
        $club = self::area();
        $giro = self::storeAccount();
        $berths = self::storeCategory('Liegegeld', CategoryKind::Income, 50, noReceipts: true);
        $crane = self::storeCategory('Kranmiete', CategoryKind::Income, 51, noReceipts: true);
        $kiosk = self::storeCategory('Kioskverkauf', CategoryKind::Income, 52);
        $parts = match ($case) {
            'category' => [[$club, $berths, 6000]],
            'split exempt' => [[$club, $berths, 4000], [$club, $crane, 2000]],
            'split uncategorised' => [[$club, $berths, 4000], [$club, null, 2000]],
            'split normal' => [[$club, $berths, 4000], [$club, $kiosk, 2000]],
            default => [],
        };
        $booking = self::storeBooking($giro, 6000, '2025-03-01', 'Prüfbuchung', parts: $parts, kind: $case === 'transfer' ? BookingKind::Transfer : BookingKind::Regular);
        if ($case === 'receipt') {
            self::storeReceipt($booking);
        }
        if ($case === 'mark') {
            self::markNoReceipt($booking);
        }

        $page = $this->client->request('GET', '/finance');
        self::assertResponseStatusCodeSame(200);
        $shown = self::listRow('Prüfbuchung', $page)->filter('.badge')->each(static fn(Crawler $badge): string => $badge->text());
        self::assertSame($listed, in_array('ohne Beleg', $shown, true), 'The tag "ohne Beleg" is wrong.');
        self::assertRows($listed ? ['Prüfbuchung'] : [], $this->client->request('GET', '/finance', ['filters' => ['hint' => 'no_receipt']]));
    }

    /**
     * The fields the bar of the rendered list sends, also those outside it that name its form,
     * with the category of this name chosen and every other select as it is offered.
     *
     * @return array<int|string, mixed>
     */
    private static function bulkValues(Crawler $list, string $category): array
    {
        $bar = $list->filter('form[data-bulk-bar]');
        $fields = $bar->filter('input[name], select[name]');
        if ($bar->attr('id') !== null) {
            $fields = $list->filter(sprintf('form[data-bulk-bar] input[name], form[data-bulk-bar] select[name], [form="%s"][name]', $bar->attr('id')));
        }
        $pairs = array_filter($fields->each(static fn(Crawler $field): ?array => self::fieldValue($field, $category)));
        parse_str(implode('&', array_map(static fn(array $pair): string => urlencode($pair[0]) . '=' . urlencode($pair[1]), $pairs)), $values);
        self::assertArrayHasKey('all', $values, 'The bar does not send "all hits".');

        return $values;
    }

    /** @return array{string, string}|null name and value the field sends, null: it sends nothing */
    private static function fieldValue(Crawler $field, string $category): ?array
    {
        $name = (string) $field->attr('name');
        if ($field->nodeName() === 'select') {
            $chosen = $field->filter('option')->reduce(static fn(Crawler $option): bool => $option->text() === $category);
            if ($chosen->count() === 0) {
                $chosen = $field->filter('option[selected]');
            }
            if ($chosen->count() === 0) {
                $chosen = $field->filter('option');
            }

            return [$name, (string) $chosen->first()->attr('value')];
        }
        if (in_array($field->attr('type'), ['checkbox', 'radio', 'submit', 'button'], true) && $field->attr('checked') === null) {
            return null;
        }

        return [$name, (string) $field->attr('value')];
    }

    /** @return list<string|null> the category of each part of the booking as it is in the database now */
    private static function categories(Booking $booking): array
    {
        self::service(EntityManagerInterface::class)->clear();

        return array_map(
            static fn(BookingPart $part): ?string => $part->getCategory()?->getName(),
            self::stored(Booking::class, ['id' => $booking->getId()])->getParts()
        );
    }
}
