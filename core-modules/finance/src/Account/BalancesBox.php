<?php

namespace Vereinshafen\Finance\Account;

use LogicException;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Twig\Environment;
use Vereinshafen\Core\Slot\SlotContributorInterface;
use Vereinshafen\Finance\FinanceAccess;
use Vereinshafen\Finance\FinanceModule;

/** The box "Kontostände" on the dashboard, for the accounts of the areas the user may read. */
#[AsTaggedItem(priority: 200)]
final class BalancesBox implements SlotContributorInterface
{
    public function __construct(
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly FinanceAccess $access,
        private readonly AccountRepository $accounts,
        private readonly BalanceService $balances,
        private readonly Environment $twig,
    ) {
    }

    public function slots(): array
    {
        return ['core.dashboard.boxes'];
    }

    public function render(string $slot, array $context): string
    {
        if ($slot !== 'core.dashboard.boxes') {
            throw new LogicException(sprintf('Unexpected slot "%s".', $slot));
        }
        if (!$this->authorization->isGranted(FinanceModule::READ)) {
            return '';
        }

        $accounts = $this->accounts->inAreas($this->access->readable());
        $balances = $this->balances->balances(
            array_map(static fn(Account $account): int => (int) $account->getId(), $accounts),
            BalanceService::today(),
        );

        return $this->twig->render('@Finance/account/_dashboard_box.html.twig', [
            'accounts' => $accounts,
            'balances' => $balances,
            'sum' => array_sum($balances),
        ]);
    }
}
