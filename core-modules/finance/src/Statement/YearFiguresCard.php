<?php

namespace Vereinshafen\Finance\Statement;

use DateTimeImmutable;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;
use Vereinshafen\Core\Area\AreaRepository;
use Vereinshafen\Core\Dashboard\DashboardWidgetInterface;
use Vereinshafen\Core\Dashboard\DashboardWidgetSize;
use Vereinshafen\Finance\Account\BalanceService;
use Vereinshafen\Finance\FinanceAccess;
use Vereinshafen\Finance\FinanceModule;

/** The card with income, expenses and surplus of the current year over the readable areas; empty without finance.read. */
final class YearFiguresCard implements DashboardWidgetInterface
{
    public function __construct(
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly FinanceAccess $access,
        private readonly AreaRepository $areas,
        private readonly StatementCalculator $calculator,
        private readonly Environment $twig,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function key(): string
    {
        return 'finance.year_figures';
    }

    public function label(): string
    {
        return $this->translator->trans('widget.year_figures', [], 'finance');
    }

    public function size(): DashboardWidgetSize
    {
        return DashboardWidgetSize::Card;
    }

    public function inDefaultSet(): bool
    {
        return false;
    }

    public function defaultOrder(): int
    {
        return 0;
    }

    public function render(): string
    {
        if (!$this->authorization->isGranted(FinanceModule::READ)) {
            return '';
        }

        $readable = $this->access->readable();
        $year = BalanceService::today()->format('Y');
        $statement = $this->calculator->compute(new StatementQuery(new DateTimeImmutable($year . '-01-01'), new DateTimeImmutable($year . '-12-31'), $readable));
        $areaIds = array_values(array_filter(
            array_map(static fn($area): int => (int) $area->getId(), $this->areas->findAll()),
            static fn(int $id): bool => $readable->contains($id),
        ));

        return $this->twig->render('@Finance/statement/_year_card.html.twig', [
            'year' => $year,
            'income' => $statement->incomeCents(),
            'expenses' => $statement->expenseCents(),
            'surplus' => $statement->surplusCents(),
            'areas' => $areaIds,
        ]);
    }
}
