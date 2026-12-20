<?php

namespace Vereinshafen\Finance\Account;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Vereinshafen\Core\Listing\Column;
use Vereinshafen\Core\Listing\ListDefinition;
use Vereinshafen\Core\Listing\ListProviderInterface;
use Vereinshafen\Finance\FinanceAccess;
use Vereinshafen\Finance\FinanceModule;

/** The accounts of the readable areas with their balance up to today and the comparison with the latest import. */
final class AccountList implements ListProviderInterface
{
    /** @var array<int, int> */
    private array $balances = [];

    /** @var array<int, BalanceCheck> */
    private array $checks = [];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UrlGeneratorInterface $urls,
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly FinanceAccess $access,
        private readonly BalanceService $balanceService,
    ) {
    }

    public static function name(): string
    {
        return 'finance.accounts';
    }

    public function access(): string
    {
        return FinanceModule::READ;
    }

    public function definition(): ListDefinition
    {
        $columns = [
            new Column('name', 'account.name', 'a.name', searchable: true, sortable: true),
            new Column('kind', 'account.kind', 'a.kind', sortable: true, template: '@Finance/account/_kind.html.twig'),
            new Column('area', 'account.area', 'ar.name', value: static fn(Account $row): string => $row->getArea()->getName(), sortable: true),
            new Column('balance', 'account.balance', 'a.id', value: fn(Account $row): int => $this->balances[(int) $row->getId()], template: '@Finance/account/_balance.html.twig'),
            new Column('check', 'account.check', 'a.id', value: fn(Account $row): ?BalanceCheck => $this->checks[(int) $row->getId()] ?? null, template: '@Finance/account/_check.html.twig'),
        ];
        if ($this->authorization->isGranted(FinanceModule::CONFIGURE) || $this->authorization->isGranted(FinanceModule::BOOK)) {
            $columns[] = new Column('actions', 'account.edit_action', 'a.id', property: 'id', template: '@Finance/account/_actions.html.twig', action: true);
        }

        return new ListDefinition(
            domain: 'finance',
            columns: $columns,
            defaultSort: 'name',
            rowLink: fn(object $row): string => $this->urls->generate('finance_index', ['filters' => ['account' => $row instanceof Account ? $row->getId() : 0]]),
            emptyKey: 'account.empty',
            loadRows: $this->loadBalances(...),
        );
    }

    public function queryBuilder(): QueryBuilder
    {
        $query = $this->entityManager->createQueryBuilder()->select('a', 'ar')->from(Account::class, 'a')->join('a.area', 'ar');
        $readable = $this->access->readable();
        if (!$readable->isAll()) {
            $query->where('ar.id IN (:readable)')->setParameter('readable', $readable->ids());
        }

        return $query;
    }

    /** @param list<object> $rows */
    private function loadBalances(array $rows): void
    {
        $ids = [];
        foreach ($rows as $row) {
            if ($row instanceof Account) {
                $ids[] = (int) $row->getId();
            }
        }
        $this->balances = $this->balanceService->balances($ids, BalanceService::today());
        $this->checks = $this->balanceService->latestChecks($ids);
    }
}
