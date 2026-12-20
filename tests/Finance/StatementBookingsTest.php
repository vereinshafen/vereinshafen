<?php

namespace Vereinshafen\Core\Tests\Finance;

use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Access\AreaSelection;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Booking\BookingKind;
use Vereinshafen\Finance\Category\Category;
use Vereinshafen\Finance\Category\CategoryKind;
use Vereinshafen\Finance\Statement\Statement;
use Vereinshafen\Finance\Statement\StatementBookings;
use Vereinshafen\Finance\Statement\StatementCalculator;
use Vereinshafen\Finance\Statement\StatementEntry;
use Vereinshafen\Finance\Statement\StatementLine;
use Vereinshafen\Finance\Statement\StatementQuery;

final class StatementBookingsTest extends FinanceTestCase
{
    /**
     * @return iterable<string, array{Closure(array<string, Booking|Category>, Statement): list<string>, list<array{string, int}>}>
     *                                                                                                                              the refs of the number, and the expected bookings with their counted cents
     */
    public static function numbers(): iterable
    {
        yield 'a category line' => [
            static fn(array $fixture, Statement $statement): array => ['c' . $fixture['tickets']->getId()],
            [['plain', 5000], ['mixed', 2500], ['split', 6000]],
        ];
        yield 'a line without category' => [
            static fn(array $fixture, Statement $statement): array => [StatementLine::NO_CATEGORY_INCOME],
            [['uncategorised', 2000], ['mixed', 1500]],
        ];
        yield 'a transfer line' => [
            static fn(array $fixture, Statement $statement): array => ['t' . $fixture['transfer']->getId()],
            [['transfer', -5000]],
        ];
        yield 'the income sum' => [
            static fn(array $fixture, Statement $statement): array => array_merge(...array_map(static fn($group): array => $group->refs(true), $statement->groups)),
            [['uncategorised', 2000], ['plain', 5000], ['mixed', 4000], ['split', 6000]],
        ];
    }

    /**
     * @param Closure(array<string, Booking|Category>, Statement): list<string> $refs
     * @param list<array{string, int}>                                          $expected
     */
    #[Test]
    #[DataProvider('numbers')]
    public function EUR_07_BookingsOfALine(Closure $refs, array $expected): void
    {
        [$club, $festival, $youth] = [self::area(), self::area('Sommerfest'), self::area('Jugend')];
        $giro = self::storeAccount();
        $tickets = self::storeCategory('Eintritt Test', CategoryKind::Income, 50);
        $stage = self::storeCategory('Bühne Test', CategoryKind::Expense, 51);
        $fixture = [
            'tickets' => $tickets,
            'plain' => self::storeBooking($giro, 5000, '2025-02-01', parts: [[$club, $tickets, 5000]]),
            'split' => self::storeBooking($giro, 9000, '2025-03-01', parts: [[$club, $tickets, 6000], [$youth, $tickets, 3000]]),
            'uncategorised' => self::storeBooking($giro, 2000, '2025-01-15'),
            'costs' => self::storeBooking($giro, -23800, '2025-04-01', parts: [[$club, $stage, -17800], [$festival, null, -6000]]),
            'outside' => self::storeBooking($giro, 100, '2024-12-31', parts: [[$club, $tickets, 100]]),
            'transfer' => self::storeBooking(null, 0, '2025-05-01', 'Umlage Jugend', parts: [[$club, null, -5000], [$youth, null, 5000]], kind: BookingKind::AreaTransfer),
            'mixed' => self::storeBooking($giro, 4000, '2025-02-01', parts: [[$festival, null, 1500], [$festival, $tickets, 2500]]),
        ];
        $query = new StatementQuery(new DateTimeImmutable('2025-01-01'), new DateTimeImmutable('2025-12-31'), AreaSelection::only([(int) $club->getId(), (int) $festival->getId()]));
        $statement = self::service(StatementCalculator::class)->compute($query);
        $chosen = $refs($fixture, $statement);

        $entries = self::service(StatementBookings::class)->find($query, $chosen);
        $names = array_flip(array_map(static fn(Booking|Category $entity): int => (int) $entity->getId(), array_filter($fixture, static fn($entity): bool => $entity instanceof Booking)));
        self::assertSame($expected, array_map(static fn(StatementEntry $entry): array => [$names[(int) $entry->booking->getId()] ?? 'unknown', $entry->cents], $entries));

        $lines = [...$statement->transfers];
        foreach ($statement->groups as $group) {
            array_push($lines, ...$group->income, ...$group->expenses);
        }
        $counted = array_sum(array_map(static fn(StatementLine $line): int => in_array($line->ref, $chosen, true) ? $line->cents : 0, $lines));
        self::assertSame($counted, array_sum(array_map(static fn(StatementEntry $entry): int => $entry->cents, $entries)), 'The bookings do not add up to the number.');
    }
}
