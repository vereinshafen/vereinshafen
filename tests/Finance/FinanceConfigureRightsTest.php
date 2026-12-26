<?php

namespace Vereinshafen\Core\Tests\Finance;

use Closure;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Vereinshafen\Core\Tests\Support\ActsAs;
use Vereinshafen\Core\Tests\Support\FinanceTestCase;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Account\AccountKinds;
use Vereinshafen\Finance\Account\AccountService;
use Vereinshafen\Finance\Category\Category;
use Vereinshafen\Finance\Category\CategoryKind;
use Vereinshafen\Finance\Category\CategoryService;
use Vereinshafen\Finance\Category\TaxSphere;
use Vereinshafen\Finance\Category\TaxSpheres;
use Vereinshafen\Finance\FinanceModule;

/** Accounts, categories and tax spheres are changed only with finance.configure. */
final class FinanceConfigureRightsTest extends FinanceTestCase
{
    /**
     * Each case: what is stored before (its result is passed on), the step under test,
     * and whether nobody acting is refused as well.
     *
     * @return iterable<string, array{Closure(): mixed, Closure, bool}>
     */
    public static function steps(): iterable
    {
        $nothing = static fn(): mixed => null;
        $accounts = static fn(): AccountService => self::service(AccountService::class);
        $categories = static fn(): CategoryService => self::service(CategoryService::class);

        yield 'AccountService create' => [$nothing, static fn(): mixed => $accounts()->create('Hafenkasse', AccountKinds::CASH, self::area(), 0, new DateTimeImmutable(self::OPENED)), true];
        yield 'AccountService update' => [static fn(): mixed => self::storeAccount(), static function (Account $account) use ($accounts): mixed {
            $accounts()->update(self::stored(Account::class, ['id' => $account->getId()]), 'Vereinskonto', AccountKinds::BANK, self::area(), 1000, new DateTimeImmutable(self::OPENED));

            return null;
        }, false];
        yield 'CategoryService create' => [$nothing, static fn(): mixed => $categories()->create('Bootspflege', CategoryKind::Expense, 60), false];
        yield 'CategoryService update' => [static fn(): mixed => self::storeCategory('Bootspflege'), static function (Category $category) use ($categories): mixed {
            $categories()->update(self::stored(Category::class, ['id' => $category->getId()]), 'Bootswartung', 61, null);

            return null;
        }, false];
        yield 'CategoryService archive' => [static fn(): mixed => self::storeCategory('Bootspflege'), static function (Category $category) use ($categories): mixed {
            $categories()->archive(self::stored(Category::class, ['id' => $category->getId()]));

            return null;
        }, false];
        yield 'CategoryService restore' => [static function (): mixed {
            $category = self::storeCategory('Bootspflege');
            $category->archiveAt(new DateTimeImmutable('2025-06-01'));

            return self::store($category);
        }, static function (Category $category) use ($categories): mixed {
            $categories()->restore(self::stored(Category::class, ['id' => $category->getId()]));

            return null;
        }, false];
        yield 'TaxSpheres save' => [$nothing, static function (): mixed {
            $spheres = [];
            foreach (self::service(EntityManagerInterface::class)->getRepository(Category::class)->findAll() as $category) {
                $spheres[(int) $category->getId()] = TaxSphere::Purpose;
            }

            return self::service(TaxSpheres::class)->save(true, $spheres);
        }, false];
    }

    /**
     * @param Closure(): mixed $prepare
     */
    #[Test]
    #[DataProvider('steps')]
    public function SEC_27_Rights(Closure $prepare, Closure $step, bool $nobodyToo): void
    {
        $container = self::getContainer();
        $prepared = ActsAs::bySystem($container, $prepare);
        $before = self::financeState();

        if ($nobodyToo) {
            ActsAs::nobody($container);
            self::assertRefused($step, $prepared, 'Nobody acting was served.');
            self::assertSame($before, self::financeState(), 'The step refused for nobody changed something.');
        }

        ActsAs::account($container, 'buchhalter', [FinanceModule::READ, FinanceModule::BOOK]);
        self::assertRefused($step, $prepared, 'An account holding finance.read and finance.book in every area was served.');
        self::assertSame($before, self::financeState(), 'The refused step changed something.');

        ActsAs::account($container, 'kassenwart', [FinanceModule::CONFIGURE]);
        $step($prepared);
        self::assertNotSame($before, self::financeState(), 'An account holding finance.configure was not served.');
    }

    private static function assertRefused(Closure $step, mixed $prepared, string $message): void
    {
        $refused = false;
        try {
            $step($prepared);
        } catch (AccessDeniedException) {
            $refused = true;
        } finally {
            self::resetEntityManager();
        }
        self::assertTrue($refused, $message);
    }

    /** @return list<list<array<string, mixed>>> accounts, categories and settings as they are in the database */
    private static function financeState(): array
    {
        return [
            self::connection()->fetchAllAssociative('SELECT * FROM finance__account ORDER BY id'),
            self::connection()->fetchAllAssociative('SELECT * FROM finance__category ORDER BY id'),
            self::connection()->fetchAllAssociative('SELECT * FROM core__setting ORDER BY name'),
        ];
    }
}
