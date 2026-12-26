<?php

namespace Vereinshafen\Core\Tests\Finance;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Account\AccountKind;
use Vereinshafen\Finance\Account\AccountService;
use Vereinshafen\Finance\Account\AccountType;
use Vereinshafen\Finance\FinanceModule;

/** AccountService refuses what AccountType refuses, at the same field and with the same texts. */
final class AccountRulesTest extends FinanceTestCase
{
    /** @return iterable<string, array{string}> */
    public static function cases(): iterable
    {
        yield 'identifier over 100 characters' => ['identifier'];
        yield 'create in an archived area' => ['create archived'];
        yield 'update into an archived area' => ['update into archived'];
        yield 'update keeping its own archived area' => ['update keeping archived'];
    }

    #[Test]
    #[DataProvider('cases')]
    public function SEC_28_RefusedLikeForm(string $case): void
    {
        $container = self::getContainer();
        [$active, $archived, $account] = ActsAs::bySystem($container, static function () use ($case): array {
            $active = self::area();
            $archived = self::area('Altes Vereinsheim');
            $account = in_array($case, ['update into archived', 'update keeping archived'], true)
                ? self::storeAccount('Girokonto', $case === 'update keeping archived' ? $archived : $active)
                : null;
            $archived->archiveAt(new DateTimeImmutable('2025-06-01'));
            self::store($archived);

            return [$active, $archived, $account];
        });
        $opened = new DateTimeImmutable(self::OPENED);
        $submitted = ['name' => 'Girokonto', 'kind' => AccountKind::Bank->value, 'area' => (string) $active->getId(), 'identifier' => '', 'opening_balance' => '0,00', 'opening_date' => $opened->format('d.m.Y')];
        $service = self::service(AccountService::class);
        $before = self::accountRows();

        if ($case === 'identifier') {
            $identifier = str_repeat('a', 101);
            $shown = self::formErrors(AccountType::class, null, ['areas' => [$active]], ['identifier' => $identifier] + $submitted, 'identifier');
            ActsAs::account($container, 'kassenwart', [FinanceModule::CONFIGURE]);
            self::assertRefusedLikeForm('identifier', $shown, static fn(): mixed => $service->create('Girokonto', AccountKind::Bank, self::fresh(Area::class, $active->getId()), 0, $opened, $identifier));
            self::assertSame($before, self::accountRows(), 'The refused call stored an account.');

            return;
        }

        if ($case === 'update keeping archived') {
            ActsAs::account($container, 'kassenwart', [FinanceModule::CONFIGURE]);
            self::assertNotNull($account);
            $service->update(self::fresh(Account::class, $account->getId()), 'Altes Girokonto', AccountKind::Bank, self::fresh(Area::class, $archived->getId(), false), 0, $opened);
            self::assertSame('Altes Girokonto', self::stored(Account::class, ['id' => $account->getId()])->getName());

            return;
        }

        // The form offers only the active areas; the archived one is not a choice.
        $shown = self::formErrors(AccountType::class, null, ['areas' => [$active]], ['area' => (string) $archived->getId()] + $submitted, 'area');
        ActsAs::account($container, 'kassenwart', [FinanceModule::CONFIGURE]);
        self::assertRefusedLikeForm('area', $shown, static function () use ($service, $account, $archived, $opened): mixed {
            $area = self::fresh(Area::class, $archived->getId());
            if ($account === null) {
                return $service->create('Hafenkasse', AccountKind::Cash, $area, 0, $opened);
            }
            $service->update(self::fresh(Account::class, $account->getId(), false), 'Girokonto', AccountKind::Bank, $area, 0, $opened);

            return null;
        });
        self::assertSame($before, self::accountRows(), 'The refused call changed the accounts.');
    }

    /**
     * The entity as the entity manager of now holds it; $clear first forgets what it held.
     *
     * @template T of Account|Area
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private static function fresh(string $class, ?int $id, bool $clear = true): object
    {
        $entityManager = self::service(EntityManagerInterface::class);
        if ($clear) {
            $entityManager->clear();
        }
        $found = $entityManager->find($class, $id);
        self::assertInstanceOf($class, $found);

        return $found;
    }

    /** @return list<array<string, mixed>> */
    private static function accountRows(): array
    {
        return self::connection()->fetchAllAssociative('SELECT * FROM finance__account ORDER BY id');
    }
}
