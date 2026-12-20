<?php

namespace Vereinshafen\Finance\Account;

use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Twig\Environment;
use Vereinshafen\Core\Slot\SlotContributorInterface;
use Vereinshafen\Finance\FinanceAccess;
use Vereinshafen\Finance\FinanceModule;
use Vereinshafen\Finance\Intake\IntakeRepository;

/** The box "Kontostände" on the dashboard, for the accounts of the areas the user may read. */
#[AsTaggedItem(priority: 200)]
final class BalancesBox implements SlotContributorInterface
{
    public function __construct(
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly FinanceAccess $access,
        private readonly AccountRepository $accounts,
        private readonly BalanceService $balances,
        private readonly IntakeRepository $intakes,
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
        $ids = array_map(static fn(Account $account): int => (int) $account->getId(), $accounts);
        $balances = $this->balances->balances($ids, BalanceService::today());
        $berlin = new DateTimeZone('Europe/Berlin');

        return $this->twig->render('@Finance/account/_dashboard_box.html.twig', [
            'accounts' => $accounts,
            'balances' => $balances,
            'imports' => array_map(static fn(DateTimeImmutable $at): DateTimeImmutable => $at->setTimezone($berlin), $this->intakes->lastImports($ids)),
            'sum' => array_sum($balances),
        ]);
    }
}
