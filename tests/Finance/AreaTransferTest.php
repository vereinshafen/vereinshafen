<?php

namespace Vereinshafen\Core\Tests\Finance;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Account\BalanceService;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Booking\BookingKind;

final class AreaTransferTest extends FinanceTestCase
{
    #[Test]
    public function FIN_07_MovesBetweenAreas(): void
    {
        $bank = (int) self::storeAccount(openingCents: 100000)->getId();
        $cash = (int) self::storeAccount('Festkasse', self::area('Sommerfest'), openingCents: 20000)->getId();

        $this->transfer('Sommerfest', 'Verein', '150,00');

        $booking = self::stored(Booking::class, []);
        self::assertResponseRedirects('/finance/bookings/' . $booking->getId());
        self::assertSame(BookingKind::AreaTransfer, $booking->getKind());
        self::assertNull($booking->getAccount());
        self::assertSame(0, $booking->getAmountCents());
        self::assertSame(['2025-03-01', 'Anteil Gemeinkosten'], [$booking->getBookedOn()->format('Y-m-d'), $booking->getPurpose()]);
        $parts = [];
        foreach ($booking->getParts() as $part) {
            $parts[] = [$part->getArea()->getName(), $part->getAmountCents()];
        }
        sort($parts);
        self::assertSame([['Sommerfest', -15000], ['Verein', 15000]], $parts);

        $balances = self::service(BalanceService::class)->balances([$bank, $cash], BalanceService::today());
        ksort($balances);
        self::assertSame([$bank => 100000, $cash => 20000], $balances);
    }

    /** @return iterable<string, array{string, string, string}> area the money goes to, amount, message */
    public static function wrongInput(): iterable
    {
        yield 'same area' => ['Sommerfest', '150,00', 'Wähle zwei verschiedene Bereiche.'];
        yield 'amount of 0' => ['Verein', '0', 'Gib einen Betrag über 0 ein.'];
    }

    #[Test]
    #[DataProvider('wrongInput')]
    public function FIN_07_WrongInputIsRefused(string $to, string $amount, string $message): void
    {
        $page = $this->transfer('Sommerfest', $to, $amount);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([$message], $page->filter('.invalid-feedback')->each(static fn(Crawler $error): string => $error->text()));
        self::assertSame(0, (int) self::connection()->fetchOne('SELECT COUNT(*) FROM finance__booking'));
    }

    private function transfer(string $from, string $to, string $amount): Crawler
    {
        return $this->save('/finance/area-transfers/new', [
            'booked_on' => '01.03.2025',
            'from' => (string) self::area($from)->getId(),
            'to' => (string) self::area($to)->getId(),
            'amount' => $amount,
            'purpose' => 'Anteil Gemeinkosten',
        ]);
    }
}
