<?php

namespace Vereinshafen\Finance\Account;

use DateTimeImmutable;
use DateTimeZone;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Vereinshafen\Core\Dashboard\DashboardWidgetInterface;
use Vereinshafen\Core\Dashboard\DashboardWidgetSize;
use Vereinshafen\Finance\FinanceAccess;
use Vereinshafen\Finance\FinanceModule;
use Vereinshafen\Finance\Intake\IntakeRepository;

/** The box "Kontostände" on the dashboard, for the accounts of the areas the user may read. */
final class BalancesBox implements DashboardWidgetInterface
{
    public function __construct(
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly FinanceAccess $access,
        private readonly AccountRepository $accounts,
        private readonly BalanceService $balances,
        private readonly IntakeRepository $intakes,
        private readonly Environment $twig,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function key(): string
    {
        return 'finance.balances';
    }

    public function label(): string
    {
        return $this->translator->trans('widget.balances', [], 'finance');
    }

    public function size(): DashboardWidgetSize
    {
        return DashboardWidgetSize::Box;
    }

    public function inDefaultSet(): bool
    {
        return true;
    }

    public function defaultOrder(): int
    {
        return 200;
    }

    public function render(): string
    {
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
