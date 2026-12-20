<?php

namespace Vereinshafen\Core\Tests\Finance;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Booking\Booking;

final class BookingPagesTest extends FinanceTestCase
{
    private const string NEW = '/finance/bookings/new';

    /** @return iterable<string, array{string, int, string, string, int, string}> direction, cents and text of 1.238,50; then the same of the 99,90 it is changed to */
    public static function directions(): iterable
    {
        yield 'expense' => ['expense', -123850, "-1.238,50\u{A0}€", 'income', 9990, "99,90\u{A0}€"];
        yield 'income' => ['income', 123850, "1.238,50\u{A0}€", 'expense', -9990, "-99,90\u{A0}€"];
    }

    #[Test]
    #[DataProvider('directions')]
    public function FIN_02_EntersAndEdits(string $direction, int $cents, string $shown, string $newDirection, int $newCents, string $newShown): void
    {
        $account = (string) self::storeAccount('Giro Nord')->getId();

        $this->save(self::NEW, ['account' => $account, 'direction' => $direction, 'amount' => '1.238,50', 'booked_on' => '05.03.2025', 'counterparty' => 'Druckerei Blattwerk', 'purpose' => 'Plakate Wintermarkt']);
        $booking = self::stored(Booking::class, []);
        $page = '/finance/bookings/' . $booking->getId();
        self::assertResponseRedirects($page, 303);
        self::assertSame([$account, $cents, '2025-03-05', 'Druckerei Blattwerk', 'Plakate Wintermarkt'], self::values($booking));
        $this->assertPageShows(['Giro Nord', $shown, '05.03.2025', 'Druckerei Blattwerk', 'Plakate Wintermarkt']);

        $this->save($page . '/edit', ['direction' => $newDirection, 'amount' => '99,90', 'booked_on' => '06.04.2025', 'counterparty' => 'Stadtwerke', 'purpose' => 'Strom im April']);
        self::assertResponseRedirects($page, 303);
        $changed = self::stored(Booking::class, []);
        self::assertSame($booking->getId(), $changed->getId());
        self::assertSame([$account, $newCents, '2025-04-06', 'Stadtwerke', 'Strom im April'], self::values($changed));
        $this->assertPageShows(['Giro Nord', $newShown, '06.04.2025', 'Stadtwerke', 'Strom im April']);
    }

    /** @return iterable<string, array{string, string}> the field and what is typed into it */
    public static function wrongInput(): iterable
    {
        yield 'amount of 0' => ['amount', '0,00'];
        yield 'negative amount' => ['amount', '-5,00'];
        yield 'unreadable amount' => ['amount', 'zwölf'];
        yield 'counterparty of 191 characters' => ['counterparty', str_repeat('x', 191)];
        yield 'date before the opening of the account' => ['booked_on', '31.12.2024'];
    }

    #[Test]
    #[DataProvider('wrongInput')]
    public function FIN_02_WrongInputIsRefused(string $field, string $typed): void
    {
        $account = self::storeAccount();

        self::assertRefusedAt($field, $this->save(self::NEW, [$field => $typed] + [
            'account' => (string) $account->getId(),
            'direction' => 'expense',
            'amount' => '12,00',
            'booked_on' => '05.03.2025',
            'counterparty' => 'Druckerei Blattwerk',
            'purpose' => 'Plakate',
        ]));
        if ($field === 'amount' && $typed !== 'zwölf') {
            self::assertStringContainsString('Gib einen Betrag über 0 ein.', $this->client->getResponse()->getContent() ?: '');
        }
        self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__booking'));
    }

    /**
     * The page the last answer leads to shows these texts.
     *
     * @param list<string> $texts
     */
    private function assertPageShows(array $texts): void
    {
        $page = $this->client->followRedirect();
        self::assertResponseStatusCodeSame(200);
        $content = $page->filter('#content')->text();
        foreach ($texts as $text) {
            // An income must not be shown with a minus sign.
            self::assertMatchesRegularExpression('/(?<![\d.-])' . preg_quote($text, '/') . '/u', $content);
        }
    }

    /** @return array{string, int, string, string, string} account id, cents, date, counterparty and purpose */
    private static function values(Booking $booking): array
    {
        return [(string) $booking->getAccount()?->getId(), $booking->getAmountCents(), $booking->getBookedOn()->format('Y-m-d'), $booking->getCounterparty(), $booking->getPurpose()];
    }
}
