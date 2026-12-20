<?php

namespace Vereinshafen\Core\Tests\Finance;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Booking\BookingInput;
use Vereinshafen\Finance\Booking\BookingRefusal;
use Vereinshafen\Finance\Booking\BookingService;
use Vereinshafen\Finance\Booking\PartInput;
use Vereinshafen\Finance\Category\Category;
use Vereinshafen\Finance\Category\CategoryKind;

final class BookingLogTest extends FinanceTestCase
{
    /** @return iterable<string, array{string}> */
    public static function writes(): iterable
    {
        yield 'create' => ['create'];
        yield 'change' => ['change'];
        yield 'split' => ['split'];
        yield 'area transfer' => ['area transfer'];
        yield 'pair anew' => ['pair anew'];
        yield 'unmark' => ['unmark'];
    }

    #[Test]
    #[DataProvider('writes')]
    public function FIN_13_EveryChangeIsLogged(string $write): void
    {
        self::actAs(self::principal('member:1', ['finance.read', 'finance.book']));
        $bank = self::storeAccount();
        $cash = self::storeAccount('Festkasse', self::area('Sommerfest'));
        $category = self::stored(Category::class, ['name' => 'Werbung']);
        $club = (int) self::area()->getId();
        $summer = (int) self::area('Sommerfest')->getId();
        $out = (int) self::storeBooking($bank, -5000, parts: [[self::area(), $category, -5000]])->getId();
        $former = (int) self::storeBooking($cash, 5000)->getId();
        $next = (int) self::storeBooking($cash, 5000, parts: [[self::area('Sommerfest'), $category, 5000]])->getId();
        $bookings = self::service(BookingService::class);
        if ($write === 'pair anew' || $write === 'unmark') {
            $bookings->markTransfer($out, $former);
            self::connection()->executeStatement('DELETE FROM finance__booking_log');
        }

        $start = gmdate('Y-m-d H:i:s');
        $day = new DateTimeImmutable('2025-03-01');
        match ($write) {
            'create' => $bookings->create(self::bookingInput($bank, '2025-03-01', -23800, $category)),
            'change' => $bookings->update($out, self::bookingInput($cash, '2025-03-01', -6000)),
            'split' => $bookings->split($out, [new PartInput($club, $category->getId(), -3000), new PartInput($summer, null, -2000)]),
            'area transfer' => $bookings->createAreaTransfer($day, $summer, $club, 15000, 'Anteil Gemeinkosten'),
            'pair anew' => $bookings->markTransfer($out, $next),
            default => $bookings->unmarkTransfer($out),
        };
        $end = gmdate('Y-m-d H:i:s');
        $created = (int) self::connection()->fetchOne('SELECT MAX(id) FROM finance__booking');

        // Booking => old and new values.
        $expected = match ($write) {
            'create' => [$created => [null, [
                'account' => 'Girokonto',
                'booked_on' => '2025-03-01',
                'amount_cents' => -23800,
                'counterparty' => 'Druckerei Blattwerk',
                'purpose' => 'Plakate',
                'kind' => 'regular',
                'partner_id' => null,
                'parts' => [self::part('Verein', 'Werbung', -23800)],
            ]]],
            'change' => [$out => [
                [
                    'account' => 'Girokonto',
                    'booked_on' => '2025-02-01',
                    'amount_cents' => -5000,
                    'counterparty' => '',
                    'purpose' => 'Testbuchung',
                    'parts' => [self::part('Verein', 'Werbung', -5000)],
                ],
                [
                    'account' => 'Festkasse',
                    'booked_on' => '2025-03-01',
                    'amount_cents' => -6000,
                    'counterparty' => 'Druckerei Blattwerk',
                    'purpose' => 'Plakate',
                    'parts' => [self::part('Sommerfest', null, -6000)],
                ],
            ]],
            'split' => [$out => [
                ['parts' => [self::part('Verein', 'Werbung', -5000)]],
                ['parts' => [self::part('Verein', 'Werbung', -3000), self::part('Sommerfest', null, -2000)]],
            ]],
            'area transfer' => [$created => [null, [
                'account' => null,
                'booked_on' => '2025-03-01',
                'amount_cents' => 0,
                'counterparty' => '',
                'purpose' => 'Anteil Gemeinkosten',
                'kind' => 'area_transfer',
                'partner_id' => null,
                'parts' => [self::part('Sommerfest', null, -15000), self::part('Verein', null, 15000)],
            ]]],
            'pair anew' => [
                $out => [['partner_id' => $former], ['partner_id' => $next]],
                $former => [['partner_id' => $out], ['partner_id' => null]],
                $next => [
                    ['kind' => 'regular', 'partner_id' => null, 'parts' => [self::part('Sommerfest', 'Werbung', 5000)]],
                    ['kind' => 'transfer', 'partner_id' => $out, 'parts' => [self::part('Sommerfest', null, 5000)]],
                ],
            ],
            default => [
                $out => [['kind' => 'transfer', 'partner_id' => $former], ['kind' => 'regular', 'partner_id' => null]],
                $former => [['kind' => 'transfer', 'partner_id' => $out], ['kind' => 'regular', 'partner_id' => null]],
            ],
        };

        $logged = [];
        foreach (self::logEntries() as $entry) {
            $id = (int) $entry->getBooking()->getId();
            self::assertArrayNotHasKey($id, $logged, 'A booking has more than one entry.');
            $logged[$id] = [$entry->getBefore(), $entry->getAfter()];
            self::assertSame('member:1', $entry->getPrincipalKey());
            $at = $entry->getAt()->format('Y-m-d H:i:s');
            self::assertTrue($start <= $at && $at <= $end, sprintf('%s is not the time of the change (UTC).', $at));
        }
        self::assertSame(self::ordered($expected), self::ordered($logged));
    }

    #[Test]
    public function FIN_13_NoChangeNoEntry(): void
    {
        self::actAs();
        $account = self::storeAccount();
        $category = self::stored(Category::class, ['name' => 'Werbung']);
        $id = (int) self::storeBooking($account, -5000)->getId();
        $bookings = self::service(BookingService::class);
        $input = self::bookingInput($account, '2025-03-01', -6000, $category);

        $bookings->update($id, $input);
        self::assertCount(1, self::logEntries());

        $bookings->update($id, $input);
        $bookings->split($id, [new PartInput((int) self::area()->getId(), $category->getId(), -6000)]);
        self::assertCount(1, self::logEntries(), 'Saving without a change left an entry.');

        // The refused call comes last: it may leave the entity manager closed.
        $tooEarly = self::bookingInput($account, '2024-12-31', -7000);
        self::assertSame(BookingRefusal::BeforeOpening, self::refusalOf(static fn() => $bookings->update($id, $tooEarly)));
        self::assertCount(1, self::logEntries(), 'A refused change left an entry.');
        self::assertSame(-6000, self::stored(Booking::class, ['id' => $id])->getAmountCents());
    }

    #[Test]
    public function FIN_13_CategoryOfTheOtherKindWithTheSameNameIsShown(): void
    {
        self::actAs();
        $account = self::storeAccount();
        $expense = self::storeCategory('Sommerfest');
        $income = self::storeCategory('Sommerfest', CategoryKind::Income);
        $id = (int) self::storeBooking($account, -5000, parts: [[self::area(), $expense, -5000]])->getId();
        $bookings = self::service(BookingService::class);

        $bookings->update($id, new BookingInput((int) $account->getId(), new DateTimeImmutable('2025-02-01'), -5000, '', 'Testbuchung', $income->getId()));

        $entries = self::logEntries();
        self::assertCount(1, $entries);
        self::assertSame(['parts' => [self::part('Verein', 'Sommerfest (Ausgabe)', -5000)]], $entries[0]->getBefore());
        self::assertSame(['parts' => [self::part('Verein', 'Sommerfest (Einnahme)', -5000)]], $entries[0]->getAfter());
    }

    private static function bookingInput(Account $account, string $day, int $cents, ?Category $category = null): BookingInput
    {
        return new BookingInput((int) $account->getId(), new DateTimeImmutable($day), $cents, 'Druckerei Blattwerk', 'Plakate', $category?->getId());
    }

    /** @return array{area: string, category: string|null, amount_cents: int} */
    private static function part(string $area, ?string $category, int $cents): array
    {
        return ['area' => $area, 'category' => $category, 'amount_cents' => $cents];
    }

    /**
     * Sorts the keys on every level, and the parts by their amount: neither order is promised.
     *
     * @param array<mixed> $values
     *
     * @return array<mixed>
     */
    private static function ordered(array $values): array
    {
        $values = array_map(static fn(mixed $value): mixed => is_array($value) ? self::ordered($value) : $value, $values);
        if (is_array($values['parts'] ?? null)) {
            usort($values['parts'], static fn(array $a, array $b): int => $a['amount_cents'] <=> $b['amount_cents']);
        }
        ksort($values);

        return $values;
    }
}
