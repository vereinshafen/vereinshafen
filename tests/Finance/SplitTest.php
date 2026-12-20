<?php

namespace Vereinshafen\Core\Tests\Finance;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\FormField;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;
use Vereinshafen\Core\Money\Euro;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Booking\BookingKind;
use Vereinshafen\Finance\Booking\BookingPart;

final class SplitTest extends FinanceTestCase
{
    use InteractsWithLiveComponents;

    #[Test]
    public function FIN_05_SplitsInTheForm(): void
    {
        $account = self::storeAccount();
        $club = (string) $account->getArea()->getId();
        $market = (string) self::area('Wintermarkt')->getId();
        $posters = (string) self::storeCategory('Plakate')->getId();
        $paper = (string) self::storeCategory('Papier')->getId();
        $booking = self::storeBooking($account, -23800);

        $split = $this->split($booking);
        self::assertSame([0 => [$club, '', 23800]], $this->shownParts());
        self::change($split, ['0.area' => $market, '0.category' => $posters, '0.amount' => '178']);
        $this->assertSum("178,00\u{A0}€", "60,00\u{A0}€");

        $split->call('addPart');
        self::assertSame([0 => [$market, $posters, 17800], 1 => [$club, '', 6000]], $this->shownParts());
        $this->assertSum("238,00\u{A0}€");

        self::change($split, ['1.amount' => '47,50']);
        $split->call('addPart');
        self::assertSame([0 => [$market, $posters, 17800], 1 => [$club, '', 4750], 2 => [$club, '', 1250]], $this->shownParts());

        $split->call('removePart', ['index' => 1]);
        self::assertSame([0 => [$market, $posters, 17800], 2 => [$club, '', 1250]], $this->shownParts());
        $this->assertSum("190,50\u{A0}€", "47,50\u{A0}€");

        self::change($split, ['2.category' => $paper, '2.amount' => '60,00']);
        $this->assertSum("238,00\u{A0}€");
        $values = $this->client->getCrawler()->selectButton('Speichern')->form()->getPhpValues();
        $this->post($booking, $values);
        self::assertResponseRedirects('/finance/bookings/' . $booking->getId(), 303);
        self::assertSame([[$market, $posters, -17800], [$club, $paper, -6000]], self::storedParts());

        // The parts of a transfer have no category, so the form offers none.
        $transfer = self::storeBooking($account, -5000, kind: BookingKind::Transfer);
        $this->split($transfer);
        self::assertCount(1, $this->client->getCrawler()->filter('[name^="booking[parts]"][name$="[amount]"]'));
        self::assertCount(0, $this->client->getCrawler()->filter('[name^="booking[parts]"][name$="[category]"]'));
    }

    #[Test]
    public function FIN_05_DifferenceIsRefused(): void
    {
        $account = self::storeAccount();
        $club = (string) $account->getArea()->getId();
        $market = (string) self::area('Wintermarkt')->getId();
        $category = (string) self::storeCategory('Plakate')->getId();
        $booking = self::storeBooking($account, -23800);

        $page = $this->client->request('GET', '/finance/bookings/' . $booking->getId());
        self::assertResponseStatusCodeSame(200);
        $typed = [
            ['area' => $market, 'category' => $category, 'amount' => '178,00'],
            ['area' => $club, 'category' => '', 'amount' => '50,00'],
        ];
        $page = $this->post($booking, array_replace_recursive($page->selectButton('Speichern')->form()->getPhpValues(), ['booking' => ['parts' => $typed]]));

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Die Teile müssen zusammen den Betrag der Buchung ergeben', $page->filter('#content')->text());
        self::assertEquals($typed, self::formParts($page));
        self::assertSame([[$club, '', -23800]], self::storedParts());
    }

    #[Test]
    public function FIN_05_RemovedPartStaysAway(): void
    {
        $account = self::storeAccount();
        $area = $account->getArea();
        $id = (string) $area->getId();
        $booking = self::storeBooking($account, 10000, parts: [[$area, null, 5000], [$area, null, 3000], [$area, null, 2000]]);
        $rest = [0 => [$id, '', 5000], 2 => [$id, '', 2000]];

        $split = $this->split($booking);
        self::assertSame([0 => [$id, '', 5000], 1 => [$id, '', 3000], 2 => [$id, '', 2000]], $this->shownParts());
        $split->call('removePart', ['index' => 1]);
        self::assertSame($rest, $this->shownParts());

        self::change($split, ['1.amount' => '35,00']);
        self::assertSame($rest, $this->shownParts());
        $this->assertSum("70,00\u{A0}€", "30,00\u{A0}€", "100,00\u{A0}€");
    }

    /** The split form of the booking, as the administrator sees it. */
    private function split(Booking $booking): TestLiveComponent
    {
        self::actAs();
        $split = $this->createLiveComponent('Finance:Split', ['bookingId' => $booking->getId()], $this->client);
        // The helper switches it off, but a refused form is answered through an exception.
        $this->client->catchExceptions(true);
        // The form is built now, while the account is set.
        $split->render();
        self::assertResponseStatusCodeSame(200);

        return $split;
    }

    /** @param array<string, string> $values "<index>.<field>" => value; an index that is not there would create the part */
    private static function change(TestLiveComponent $split, array $values): void
    {
        foreach ($values as $field => $value) {
            $split->set('booking.parts.' . $field, $value);
            self::assertResponseStatusCodeSame(200);
        }
    }

    /** @param array<string, mixed> $values */
    private function post(Booking $booking, array $values): Crawler
    {
        return $this->client->request('POST', sprintf('/finance/bookings/%d/split', $booking->getId()), $values, [], ['HTTP_ORIGIN' => 'http://localhost']);
    }

    /** @param string|null $rest null: everything is distributed, whatever the form then says about it */
    private function assertSum(string $sum, ?string $rest = null, string $amount = "238,00\u{A0}€"): void
    {
        $text = $this->client->getCrawler()->text();
        self::assertStringContainsString(sprintf('Summe der Teile: %s von %s', $sum, $amount), $text);
        if ($rest !== null) {
            self::assertStringContainsString('Noch nicht verteilt: ' . $rest, $text);
        }
    }

    /** @return array<array-key, array{string, string, int}> index => area id, category id and cents of the parts in the component */
    private function shownParts(): array
    {
        self::assertResponseStatusCodeSame(200);

        return array_map(
            static fn(array $part): array => [$part['area'], $part['category'], Euro::parse($part['amount'])->cents],
            self::formParts($this->client->getCrawler())
        );
    }

    /** @return array<array-key, array{area: string, category: string, amount: string}> index => fields as they stand in the form */
    private static function formParts(Crawler $page): array
    {
        $form = $page->selectButton('Speichern')->form();
        $parts = [];
        foreach ($page->filter('[name^="booking[parts]"][name$="[amount]"]')->extract(['name']) as $name) {
            $prefix = substr((string) $name, 0, -strlen('[amount]'));
            $fields = [];
            foreach (['area', 'category', 'amount'] as $field) {
                $input = $form->get(sprintf('%s[%s]', $prefix, $field));
                self::assertInstanceOf(FormField::class, $input);
                $value = $input->getValue();
                self::assertIsString($value);
                $fields[$field] = $value;
            }
            $parts[(int) substr($prefix, strlen('booking[parts]['))] = $fields;
        }

        return $parts;
    }

    /** @return list<array{string, string, int}> area id, category id and signed cents of the parts of the only booking */
    private static function storedParts(): array
    {
        return array_map(
            static fn(BookingPart $part): array => [(string) $part->getArea()->getId(), (string) $part->getCategory()?->getId(), $part->getAmountCents()],
            self::stored(Booking::class, [])->getParts()
        );
    }
}
