<?php

namespace Vereinshafen\Core\Tests\Finance;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Booking\BookingService;

final class TransferPagesTest extends FinanceTestCase
{
    #[Test]
    public function FIN_06_OnThePage(): void
    {
        self::actAs();
        $bank = self::storeAccount();
        $savings = self::storeAccount('Sparkonto');
        $cash = self::storeAccount('Barkasse');
        $out = (int) self::storeBooking($bank, -20000, purpose: 'Aufladung')->getId();
        $in = (int) self::storeBooking($savings, 20000, '2025-02-03', 'Gutschrift')->getId();
        // None of these fits: another amount, the same account, paired already.
        self::storeBooking($savings, 19999);
        self::storeBooking($bank, 20000);
        self::service(BookingService::class)->markTransfer(
            (int) self::storeBooking($cash, -20000)->getId(),
            (int) self::storeBooking($savings, 20000)->getId()
        );

        $form = $this->show($out)->filter('form[action$="/transfer"]')->selectButton('Als Umbuchung markieren')->form();
        $partner = $form['partner'];
        self::assertInstanceOf(ChoiceFormField::class, $partner);
        // The empty value stands for "no partner yet".
        self::assertSame([(string) $in], array_values(array_diff($partner->availableOptionValues(), [''])));

        $this->client->submit($form, ['partner' => (string) $in]);
        self::assertResponseRedirects();
        self::assertSame(['transfer', $in], self::state($out));
        self::assertSame(['transfer', $out], self::state($in));
        self::assertNames('Gutschrift', $this->show($out));
        $page = $this->show($in);
        self::assertNames('Aufladung', $page);

        $this->client->submit($page->filter('form[action$="/regular"]')->selectButton('Umbuchung aufheben')->form());
        self::assertResponseRedirects();
        self::assertSame(['regular', null], self::state($out));
        self::assertSame(['regular', null], self::state($in));
        self::assertStringNotContainsString('Aufladung', self::textOutsideTheChoice($this->show($in)));
    }

    private function show(int $bookingId): Crawler
    {
        $page = $this->client->request('GET', '/finance/bookings/' . $bookingId);
        self::assertResponseStatusCodeSame(200);

        return $page;
    }

    private static function assertNames(string $purpose, Crawler $page): void
    {
        self::assertStringContainsString($purpose, self::textOutsideTheChoice($page), 'The page does not name the other side.');
    }

    /** The choice of a partner names bookings that are not the other side; the change log names the former one. */
    private static function textOutsideTheChoice(Crawler $page): string
    {
        $text = str_replace($page->filter('form[action$="/transfer"]')->text(''), '', $page->filter('body')->text());
        foreach ($page->filter('[data-log-row]') as $row) {
            $text = str_replace((new Crawler($row))->text(''), '', $text);
        }

        return $text;
    }

    /** @return array{string, int|null} kind and id of the partner */
    private static function state(int $bookingId): array
    {
        $booking = self::stored(Booking::class, ['id' => $bookingId]);

        return [$booking->getKind()->value, $booking->getPartner()?->getId()];
    }
}
