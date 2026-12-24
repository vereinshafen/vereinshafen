<?php

namespace Vereinshafen\Core\Tests\Finance;

use Closure;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Access\AreaSelection;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Account\AccountKind;
use Vereinshafen\Finance\Account\BalanceService;
use Vereinshafen\Finance\Booking\Booking;
use Vereinshafen\Finance\Booking\BookingKind;
use Vereinshafen\Finance\Booking\BookingService;
use Vereinshafen\Finance\Category\Category;
use Vereinshafen\Finance\Category\CategoryKind;
use Vereinshafen\Finance\Category\TaxSphere;
use Vereinshafen\Finance\Category\TaxSpheres;
use Vereinshafen\Finance\Statement\Statement;
use Vereinshafen\Finance\Statement\StatementAccount;
use Vereinshafen\Finance\Statement\StatementCalculator;
use Vereinshafen\Finance\Statement\StatementLine;
use Vereinshafen\Finance\Statement\StatementQuery;

final class StatementCalculatorTest extends FinanceTestCase
{
    #[Test]
    public function EUR_01_SumsPerCategory(): void
    {
        [$club, $festival, $youth] = [self::area(), self::area('Sommerfest'), self::area('Jugend')];
        $giro = self::storeAccount();
        $youthAccount = self::storeAccount('Jugendkasse', $youth, openedOn: '2024-01-01');
        $fees = self::storeCategory('Beiträge Test', CategoryKind::Income, 50);
        $tickets = self::storeCategory('Eintritt Test', CategoryKind::Income, 51);
        $stage = self::storeCategory('Bühne Test', CategoryKind::Expense, 52);
        $drinks = self::storeCategory('Getränke Test', CategoryKind::Expense, 53);
        $old = self::storeCategory('Altes Vereinsheim', CategoryKind::Expense, 54);

        // The first and the last day count, the days around them don't.
        self::storeBooking($giro, 5000, '2025-01-01', parts: [[$club, $fees, 5000]]);
        self::storeBooking($giro, 2000, '2025-12-31', parts: [[$club, $fees, 2000]]);
        self::storeBooking($youthAccount, 100000, '2024-12-31', parts: [[$club, $fees, 100000]]);
        self::storeBooking($giro, 100000, '2026-01-01', parts: [[$club, $fees, 100000]]);
        // Split parts count in their own area and category.
        self::storeBooking($giro, -23800, '2025-03-01', parts: [[$club, $stage, -17800], [$festival, $drinks, -6000]]);
        self::storeBooking($giro, 9000, '2025-04-01', parts: [[$festival, $tickets, 7000], [$youth, $tickets, 2000]]);
        // An area outside the selection.
        self::storeBooking($youthAccount, 30000, '2025-05-01', parts: [[$youth, $fees, 30000]]);
        // An archived category still counts.
        self::storeBooking($giro, -1500, '2025-05-01', parts: [[$club, $old, -1500]]);
        $old->archiveAt(new DateTimeImmutable('2025-06-01'));
        self::service(EntityManagerInterface::class)->flush();

        $statement = self::compute('2025-01-01', '2025-12-31', $club, $festival);
        self::assertSame([[null, [
            self::ref($fees) => ['Beiträge Test', 7000, 2],
            self::ref($tickets) => ['Eintritt Test', 7000, 1],
        ], [
            self::ref($stage) => ['Bühne Test', -17800, 1],
            self::ref($drinks) => ['Getränke Test', -6000, 1],
            self::ref($old) => ['Altes Vereinsheim', -1500, 1],
        ]]], self::groupsOf($statement));
        self::assertSame(14000, $statement->incomeCents());
        self::assertSame(-25300, $statement->expenseCents());
        self::assertSame(-11300, $statement->surplusCents());
        self::assertSame([], $statement->transfers);
        self::assertSame(0, $statement->uncategorisedBookings);

        $festivalOnly = self::compute('2025-01-01', '2025-12-31', $festival);
        self::assertSame([[null, [self::ref($tickets) => ['Eintritt Test', 7000, 1]], [self::ref($drinks) => ['Getränke Test', -6000, 1]]]], self::groupsOf($festivalOnly));
        self::assertSame(1000, $festivalOnly->surplusCents());
    }

    #[Test]
    public function EUR_02_SumOfAreas(): void
    {
        [$club, $festival, $youth] = [self::area(), self::area('Sommerfest'), self::area('Jugend')];
        $giro = self::storeAccount();
        $cash = self::storeAccount('Jugendkasse', $youth, AccountKind::Cash);
        $tickets = self::storeCategory('Eintritt Test', CategoryKind::Income, 50);
        $stage = self::storeCategory('Bühne Test', CategoryKind::Expense, 51);

        self::storeBooking($giro, 5000, '2025-02-01', parts: [[$club, $tickets, 5000]]);
        self::storeBooking($giro, 9000, '2025-03-01', parts: [[$club, $tickets, 6000], [$festival, $tickets, 2000], [$youth, $tickets, 1000]]);
        self::storeBooking($giro, -23800, '2025-04-01', parts: [[$club, $stage, -17800], [$festival, null, -6000]]);
        self::storeBooking($cash, -1200, '2025-04-02', parts: [[$youth, $stage, -1200]]);
        self::storeBooking($cash, 700, '2025-04-03', parts: [[$youth, null, 700]]);
        self::storeBooking(null, 0, '2025-06-01', 'Umlage Sommerfest', parts: [[$club, null, -5000], [$festival, null, 5000]], kind: BookingKind::AreaTransfer);
        self::storeBooking(null, 0, '2025-06-02', 'Umlage Jugend', parts: [[$festival, null, -1000], [$youth, null, 1000]], kind: BookingKind::AreaTransfer);
        self::pair(self::storeBooking($giro, -2000, '2025-07-01'), self::storeBooking($cash, 2000, '2025-07-01'));

        $single = [];
        foreach ([$club, $festival, $youth] as $area) {
            $single[(int) $area->getId()] = self::totals(self::compute('2025-01-01', '2025-12-31', $area));
        }
        foreach ([[$club, $festival], [$club, $festival, $youth]] as $areas) {
            $expected = [];
            foreach ($areas as $area) {
                foreach ($single[(int) $area->getId()] as $key => $cents) {
                    $expected[$key] = ($expected[$key] ?? 0) + $cents;
                }
            }
            ksort($expected);
            self::assertSame($expected, self::totals(self::compute('2025-01-01', '2025-12-31', ...$areas)), count($areas) . ' areas');
        }
    }

    /**
     * Every case has a regular booking of 10,00 € in each of the areas "Verein" and "Sommerfest".
     *
     * @return iterable<string, array{Closure(Area, Area, Area): array{list<Area>, list<array{int, int, string}>}}>
     *                                                                                                              builds the transfers, returns the selected areas and the expected transfer lines (booking id of the ref, cents, day)
     */
    public static function transfers(): iterable
    {
        yield 'an area transfer leaving the selection' => [static function (Area $club, Area $festival, Area $youth): array {
            $transfer = self::storeBooking(null, 0, '2025-06-01', 'Umlage Sommerfest', parts: [[$club, null, -5000], [$festival, null, 5000]], kind: BookingKind::AreaTransfer);

            return [[$club], [[(int) $transfer->getId(), -5000, '2025-06-01']]];
        }];
        yield 'an account transfer into the selection' => [static function (Area $club, Area $festival, Area $youth): array {
            $from = self::storeBooking(self::storeAccount('Jugendkasse', $youth), -2000, '2025-07-01');
            $to = self::storeBooking(self::storeAccount('Festkasse', $festival), 2000, '2025-07-01');
            self::pair($from, $to);

            return [[$festival], [[min((int) $from->getId(), (int) $to->getId()), 2000, '2025-07-01']]];
        }];
        yield 'a transfer with both sides inside the selection' => [static function (Area $club, Area $festival, Area $youth): array {
            self::storeBooking(null, 0, '2025-06-01', 'Umlage Sommerfest', parts: [[$club, null, -5000], [$festival, null, 5000]], kind: BookingKind::AreaTransfer);
            self::pair(self::storeBooking(self::storeAccount('Vereinskasse', $club), -2000, '2025-07-01'), self::storeBooking(self::storeAccount('Festkasse', $festival), 2000, '2025-07-01'));

            return [[$club, $festival], []];
        }];
        yield 'a transfer without its other side' => [static function (Area $club, Area $festival, Area $youth): array {
            $transfer = self::storeBooking(self::storeAccount('Vereinskasse', $club), 3000, '2025-08-01', kind: BookingKind::Transfer);

            return [[$club], [[(int) $transfer->getId(), 3000, '2025-08-01']]];
        }];
    }

    /** @param Closure(Area, Area, Area): array{list<Area>, list<array{int, int, string}>} $case */
    #[Test]
    #[DataProvider('transfers')]
    public function EUR_02_TransfersSection(Closure $case): void
    {
        [$club, $festival, $youth] = [self::area(), self::area('Sommerfest'), self::area('Jugend')];
        $tickets = self::storeCategory('Eintritt Test', CategoryKind::Income, 50);
        self::storeBooking(self::storeAccount(), 2000, '2025-02-01', parts: [[$club, $tickets, 1000], [$festival, $tickets, 1000]]);
        self::actAs();
        [$areas, $expected] = $case($club, $festival, $youth);

        $statement = self::compute('2025-01-01', '2025-12-31', ...$areas);
        $lines = array_map(static fn(StatementLine $line): array => [$line->ref, $line->cents, $line->date?->format('Y-m-d')], $statement->transfers);
        self::assertSame(array_map(static fn(array $line): array => ['t' . $line[0], $line[1], $line[2]], $expected), $lines);
        self::assertSame(array_sum(array_column($expected, 1)), $statement->transferCents());
        // Transfers don't count in the surplus, and their lines are no income or expense.
        self::assertSame(1000 * count($areas), $statement->incomeCents());
        self::assertSame(0, $statement->expenseCents());
        self::assertSame(1000 * count($areas), $statement->surplusCents());
        self::assertSame([self::ref($tickets)], $statement->refs());
    }

    #[Test]
    public function EUR_03_GroupedBySphere(): void
    {
        $club = self::area();
        $giro = self::storeAccount();
        $donations = self::storeCategory('Spenden Test', CategoryKind::Income, 50, TaxSphere::Ideal);
        $interest = self::storeCategory('Zinsen Test', CategoryKind::Income, 51, TaxSphere::Asset);
        $courses = self::storeCategory('Kursgebühren Test', CategoryKind::Income, 52, TaxSphere::Purpose);
        $bar = self::storeCategory('Ausschank Test', CategoryKind::Income, 53, TaxSphere::Commercial);
        $purchase = self::storeCategory('Einkauf Ausschank Test', CategoryKind::Expense, 54, TaxSphere::Commercial);
        self::storeBooking($giro, 10000, '2025-02-01', parts: [[$club, $donations, 10000]]);
        self::storeBooking($giro, 50, '2025-02-02', parts: [[$club, $interest, 50]]);
        self::storeBooking($giro, 3000, '2025-02-03', parts: [[$club, $courses, 3000]]);
        self::storeBooking($giro, 4000, '2025-02-04', parts: [[$club, $bar, 8000], [$club, $purchase, -4000]]);
        self::storeBooking($giro, 500, '2025-02-05');
        self::storeBooking($giro, -300, '2025-02-06');

        $missing = [];
        foreach (self::service(EntityManagerInterface::class)->getRepository(Category::class)->findAll() as $category) {
            if ($category->getSphere() === null) {
                $missing[(int) $category->getId()] = TaxSphere::Ideal;
            }
        }
        self::assertSame([], self::service(TaxSpheres::class)->save(true, $missing));

        $statement = self::compute('2025-01-01', '2025-12-31', $club);
        self::assertTrue($statement->bySphere);
        self::assertSame([
            ['ideal', [self::ref($donations) => ['Spenden Test', 10000, 1]], []],
            ['asset', [self::ref($interest) => ['Zinsen Test', 50, 1]], []],
            ['purpose', [self::ref($courses) => ['Kursgebühren Test', 3000, 1]], []],
            ['commercial', [self::ref($bar) => ['Ausschank Test', 8000, 1]], [self::ref($purchase) => ['Einkauf Ausschank Test', -4000, 1]]],
            [null, [StatementLine::NO_CATEGORY_INCOME => ['', 500, 1]], [StatementLine::NO_CATEGORY_EXPENSE => ['', -300, 1]]],
        ], self::groupsOf($statement));
        $sums = [];
        foreach ($statement->groups as $group) {
            if ($group->refs() !== []) {
                $sums[] = [$group->sphere?->value, $group->incomeCents(), $group->expenseCents(), $group->surplusCents()];
            }
        }
        self::assertSame([['ideal', 10000, 0, 10000], ['asset', 50, 0, 50], ['purpose', 3000, 0, 3000], ['commercial', 8000, -4000, 4000], [null, 500, -300, 200]], $sums);
        self::assertSame(17250, $statement->surplusCents());

        self::assertSame([], self::service(TaxSpheres::class)->save(false, []));
        $plain = self::compute('2025-01-01', '2025-12-31', $club);
        self::assertFalse($plain->bySphere);
        self::assertSame([[null, [
            self::ref($donations) => ['Spenden Test', 10000, 1],
            self::ref($interest) => ['Zinsen Test', 50, 1],
            self::ref($courses) => ['Kursgebühren Test', 3000, 1],
            self::ref($bar) => ['Ausschank Test', 8000, 1],
            StatementLine::NO_CATEGORY_INCOME => ['', 500, 1],
        ], [
            self::ref($purchase) => ['Einkauf Ausschank Test', -4000, 1],
            StatementLine::NO_CATEGORY_EXPENSE => ['', -300, 1],
        ]]], self::groupsOf($plain));
        self::assertSame(17250, $plain->surplusCents());
    }

    #[Test]
    public function EUR_04_WithoutCategory(): void
    {
        $club = self::area();
        $giro = self::storeAccount();
        $tickets = self::storeCategory('Eintritt Test', CategoryKind::Income, 50);
        self::storeBooking($giro, 4800, '2025-02-01');
        self::storeBooking($giro, 1200, '2025-02-02');
        self::storeBooking($giro, -2500, '2025-02-03');
        self::storeBooking($giro, 10000, '2025-02-04', parts: [[$club, $tickets, 7000], [$club, null, 3000]]);
        // Outside the period, and a transfer, whose parts never have a category.
        self::storeBooking($giro, 900, '2026-01-01');
        self::storeBooking($giro, 3000, '2025-02-05', kind: BookingKind::Transfer);

        $statement = self::compute('2025-01-01', '2025-12-31', $club);
        self::assertSame([[null, [
            self::ref($tickets) => ['Eintritt Test', 7000, 1],
            StatementLine::NO_CATEGORY_INCOME => ['', 9000, 3],
        ], [
            StatementLine::NO_CATEGORY_EXPENSE => ['', -2500, 1],
        ]]], self::groupsOf($statement));
        self::assertSame(4, $statement->uncategorisedBookings);
        self::assertSame(16000, $statement->incomeCents());
        self::assertSame(-2500, $statement->expenseCents());
    }

    #[Test]
    public function EUR_09_BalancesPerAccount(): void
    {
        [$club, $festival, $youth] = [self::area(), self::area('Sommerfest'), self::area('Jugend')];
        $giro = self::storeAccount(openingCents: 10000, openedOn: '2024-01-01');
        $cash = self::storeAccount('Barkasse', $festival, AccountKind::Cash, 500, '2024-01-01');
        $fees = self::storeCategory('Beiträge Test', CategoryKind::Income, 50);
        $tickets = self::storeCategory('Eintritt Test', CategoryKind::Income, 51);
        $stage = self::storeCategory('Bühne Test', CategoryKind::Expense, 52);

        // Before and after the period: only in the opening and not in the closing balance.
        self::storeBooking($giro, 1500, '2024-06-01', parts: [[$club, $fees, 1500]]);
        self::storeBooking($giro, 700, '2026-01-01', parts: [[$club, $fees, 700]]);
        self::storeBooking($giro, 5000, '2025-01-01', parts: [[$club, $fees, 5000]]);
        // A split booking counts in full on its account, also with a part outside the selection.
        self::storeBooking($giro, 9000, '2025-03-01', parts: [[$club, $tickets, 6000], [$youth, $tickets, 3000]]);
        // A refund in an income category is an expense of the account.
        self::storeBooking($giro, -1000, '2025-04-01', parts: [[$club, $fees, -1000]]);
        self::storeBooking($giro, -2500, '2025-05-01', parts: [[$festival, $stage, -2500]]);
        self::storeBooking($giro, -300, '2025-12-31');
        self::storeBooking($cash, -400, '2025-08-01', parts: [[$festival, $stage, -400]]);
        // Transfers: a pair between the two accounts and one without its other side.
        self::pair(self::storeBooking($giro, -2000, '2025-07-01'), self::storeBooking($cash, 2000, '2025-07-01'));
        self::storeBooking($giro, 3000, '2025-09-01', kind: BookingKind::Transfer);
        // A move between areas has no account and does not appear.
        self::storeBooking(null, 0, '2025-06-01', 'Umlage Sommerfest', parts: [[$club, null, -5000], [$festival, null, 5000]], kind: BookingKind::AreaTransfer);

        $statement = self::compute('2025-01-01', '2025-12-31', $club, $festival);
        self::assertSame([
            [(int) $cash->getId(), 'Barkasse', AccountKind::Cash, 500, 0, -400, 2000, 2100],
            [(int) $giro->getId(), 'Girokonto', AccountKind::Bank, 11500, 14000, -3800, 1000, 22700],
        ], array_map(static fn(StatementAccount $account): array => [
            $account->accountId, $account->name, $account->kind,
            $account->openingCents, $account->incomeCents, $account->expenseCents, $account->transferCents, $account->closingCents,
        ], $statement->accounts));
        $balances = self::service(BalanceService::class);
        foreach ($statement->accounts as $account) {
            self::assertSame($account->closingCents, $account->openingCents + $account->incomeCents + $account->expenseCents + $account->transferCents, $account->name . ' does not add up.');
            self::assertSame($balances->balance($account->accountId, new DateTimeImmutable('2025-12-31')), $account->closingCents, $account->name . ' does not close with its balance.');
        }
    }

    /**
     * Every case selects the area "Verein" for 2025; "Jugend" exists as well.
     *
     * @return iterable<string, array{Closure(Area, Area): void, list<array{string, int, int}>}>
     *                                                                                           builds the accounts; the expected rows: name, opening and closing cents
     */
    public static function accountsOfTheSelection(): iterable
    {
        yield 'an account opened within the period starts with its opening balance' => [static function (Area $club, Area $youth): void {
            self::storeBooking(self::storeAccount('Neukonto', $club, openingCents: 2500, openedOn: '2025-03-01'), 100, '2025-04-01');
        }, [['Neukonto', 2500, 2600]]];
        yield 'an account opened after the end is left out' => [static function (Area $club, Area $youth): void {
            self::storeAccount('Spätkonto', $club, openingCents: 2500, openedOn: '2026-01-01');
        }, []];
        yield 'an account of an area outside the selection is left out' => [static function (Area $club, Area $youth): void {
            self::storeBooking(self::storeAccount('Jugendkasse', $youth, AccountKind::Cash, 800, '2024-01-01'), 100, '2025-04-01');
        }, []];
        yield 'the accounts are ordered by name' => [static function (Area $club, Area $youth): void {
            self::storeAccount('Zahlkonto', $club, openingCents: 300, openedOn: '2024-01-01');
            self::storeAccount('Ankerkasse', $club, AccountKind::Cash, 100, '2024-01-01');
            self::storeAccount('Mittelkonto', $club, AccountKind::Paypal, 200, '2024-01-01');
        }, [['Ankerkasse', 100, 100], ['Mittelkonto', 200, 200], ['Zahlkonto', 300, 300]]];
    }

    /**
     * @param Closure(Area, Area): void     $case
     * @param list<array{string, int, int}> $expected
     */
    #[Test]
    #[DataProvider('accountsOfTheSelection')]
    public function EUR_09_AccountsOfTheSelection(Closure $case, array $expected): void
    {
        [$club, $youth] = [self::area(), self::area('Jugend')];
        $case($club, $youth);

        $statement = self::compute('2025-01-01', '2025-12-31', $club);
        self::assertSame($expected, array_map(static fn(StatementAccount $account): array => [$account->name, $account->openingCents, $account->closingCents], $statement->accounts));
    }

    private static function compute(string $from, string $to, Area ...$areas): Statement
    {
        $ids = array_values(array_map(static fn(Area $area): int => (int) $area->getId(), $areas));

        return self::service(StatementCalculator::class)->compute(new StatementQuery(new DateTimeImmutable($from), new DateTimeImmutable($to), AreaSelection::only($ids)));
    }

    private static function ref(Category $category): string
    {
        return 'c' . $category->getId();
    }

    /** Marks the two bookings as the two sides of a transfer between accounts. */
    private static function pair(Booking $from, Booking $to): void
    {
        self::actAs();
        self::service(BookingService::class)->markTransfer((int) $from->getId(), (int) $to->getId());
    }

    /**
     * The groups with at least one line: sphere, income lines and expense lines as ref => [label, cents, bookings].
     *
     * @return list<array{string|null, array<string, array{string, int, int}>, array<string, array{string, int, int}>}>
     */
    private static function groupsOf(Statement $statement): array
    {
        $groups = [];
        foreach ($statement->groups as $group) {
            if ($group->income !== [] || $group->expenses !== []) {
                $groups[] = [$group->sphere?->value, self::linesOf($group->income), self::linesOf($group->expenses)];
            }
        }

        return $groups;
    }

    /**
     * @param list<StatementLine> $lines
     *
     * @return array<string, array{string, int, int}>
     */
    private static function linesOf(array $lines): array
    {
        $result = [];
        foreach ($lines as $line) {
            $result[$line->ref] = [$line->label, $line->cents, $line->bookings];
        }

        return $result;
    }

    /** @return array<string, int> the cents of every income and expense line by ref, and the sums, sorted by key */
    private static function totals(Statement $statement): array
    {
        $totals = [
            ':expenses' => $statement->expenseCents(),
            ':income' => $statement->incomeCents(),
            ':surplus' => $statement->surplusCents(),
            ':transfers' => $statement->transferCents(),
        ];
        foreach ($statement->groups as $group) {
            foreach ([...$group->income, ...$group->expenses] as $line) {
                $totals[$line->ref] = $line->cents;
            }
        }
        ksort($totals);

        return $totals;
    }
}
