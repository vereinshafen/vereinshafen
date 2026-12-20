<?php

namespace Vereinshafen\Core\Tests\Finance;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Account\BalanceCheck;
use Vereinshafen\Finance\Account\BalanceService;

final class BalanceServiceTest extends FinanceTestCase
{
    #[Test]
    public function FIN_11_ComputedBalance(): void
    {
        $account = self::storeAccount(openingCents: 100000);
        $empty = self::storeAccount('Barkasse', openingCents: -300);
        $other = self::storeAccount('PayPal');
        $today = BalanceService::today();
        self::storeBooking($account, 25000, '2025-02-01', parts: [[self::area(), null, 20000], [self::area('Sommerfest'), null, 5000]]);
        self::storeBooking($account, -5050, '2025-02-28');
        self::storeBooking($account, 999, '2025-03-01');
        self::storeBooking($account, 70000, $today->modify('+1 day')->format('Y-m-d'));
        self::storeBooking($other, 4000, '2025-02-10');

        $balances = self::service(BalanceService::class);
        $id = (int) $account->getId();
        foreach ([self::OPENED => 100000, '2025-02-27' => 125000, '2025-02-28' => 119950, $today->format('Y-m-d') => 120949] as $day => $expected) {
            self::assertSame($expected, $balances->balance($id, new DateTimeImmutable($day)), 'On ' . $day);
        }
        self::assertSame(-300, $balances->balance((int) $empty->getId(), $today));

        // Several accounts at once.
        $several = $balances->balances([$id, (int) $empty->getId()], $today);
        ksort($several);
        self::assertSame([$id => 120949, (int) $empty->getId() => -300], $several);
    }

    /**
     * The account has 1.050,00 € at the end of February 2025 and 1.030,00 € at the end of March.
     *
     * @return iterable<string, array{list<array{int|null, string|null}>, array{string, int, int}|null, bool}> closing balance and date of each import; day, computed and stated balance of the check; whether they match
     */
    public static function imports(): iterable
    {
        yield 'equal' => [[[105000, '2025-02-28']], ['2025-02-28', 105000, 105000], true];
        yield 'different' => [[[104000, '2025-02-28']], ['2025-02-28', 105000, 104000], false];
        yield 'later import without a closing balance' => [[[103000, '2025-03-31'], [null, null]], ['2025-03-31', 103000, 103000], true];
        yield 'none' => [[], null, false];
    }

    /**
     * @param list<array{int|null, string|null}> $imports
     * @param array{string, int, int}|null       $expected
     */
    #[Test]
    #[DataProvider('imports')]
    public function FIN_11_ComparedWithTheImport(array $imports, ?array $expected, bool $matches): void
    {
        $account = self::storeAccount(openingCents: 100000);
        self::storeBooking($account, 5000, '2025-02-28');
        self::storeBooking($account, -2000, '2025-03-01');
        $intakes = [];
        foreach ($imports as [$cents, $day]) {
            $intakes[] = self::storeIntake($account, $cents, $day);
        }

        $balances = self::service(BalanceService::class);
        $checks = $balances->latestChecks([(int) $account->getId()]);
        if ($expected === null) {
            self::assertSame([], $checks);

            return;
        }
        self::assertSame([(int) $account->getId()], array_keys($checks));
        // The first import is the one that states the balance.
        foreach ([$checks[(int) $account->getId()], $balances->compare((int) $intakes[0]->getId())] as $check) {
            self::assertSame($expected, self::values($check));
            self::assertSame($matches, $check->matches());
            self::assertSame($expected[1] - $expected[2], $check->differenceCents());
        }
    }

    /** @return array{string, int, int} */
    private static function values(BalanceCheck $check): array
    {
        return [$check->on->format('Y-m-d'), $check->computedCents, $check->statedCents];
    }
}
