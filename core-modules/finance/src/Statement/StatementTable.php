<?php

namespace Vereinshafen\Finance\Statement;

use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Money\Euro;
use Vereinshafen\Core\Settings\Settings;
use Vereinshafen\Core\Spreadsheet\SheetRow;
use Vereinshafen\Core\Spreadsheet\SpreadsheetWriter;
use Vereinshafen\Finance\Account\BalanceService;

/** Writes the statement as a table file with one sheet. */
final readonly class StatementTable
{
    public function __construct(
        private SpreadsheetWriter $writer,
        private Settings $settings,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param list<string> $areaNames
     *
     * @return string path of a temporary .xlsx file; the caller deletes it
     */
    public function write(Statement $statement, array $areaNames): string
    {
        $from = $statement->query->from->format('d.m.Y');
        $to = $statement->query->to->format('d.m.Y');
        $rows = [
            new SheetRow([$this->t('statement.pdf_title')], true),
            new SheetRow([(string) $this->settings->get('club.name')]),
            new SheetRow([$this->t('statement.pdf_period', ['%from%' => $from, '%to%' => $to])]),
            new SheetRow([$this->t('statement.areas') . ': ' . implode(', ', $areaNames)]),
            new SheetRow([$this->t('statement.pdf_created', ['%date%' => BalanceService::today()->format('d.m.Y')])]),
            new SheetRow([]),
        ];

        foreach ($statement->groups as $group) {
            if ($statement->bySphere) {
                $rows[] = new SheetRow([$group->sphere !== null ? $this->t('sphere.kinds.' . $group->sphere->value) : $this->t('statement.no_sphere')], true);
            }
            foreach ([['statement.income', 'statement.income_sum', $group->income, $group->incomeCents()], ['statement.expenses', 'statement.expenses_sum', $group->expenses, $group->expenseCents()]] as [$title, $sum, $lines, $cents]) {
                $rows[] = new SheetRow([$this->t($title)], true);
                foreach ($lines as $line) {
                    $label = in_array($line->ref, [StatementLine::NO_CATEGORY_INCOME, StatementLine::NO_CATEGORY_EXPENSE], true)
                        ? $this->t('statement.no_category') . ' (' . $this->translator->trans('statement.bookings', ['%count%' => $line->bookings], 'finance') . ')'
                        : $line->label;
                    $rows[] = new SheetRow([$label, new Euro($line->cents)]);
                }
                $rows[] = new SheetRow([$this->t($sum), new Euro($cents)], true);
            }
            $rows[] = new SheetRow([]);
        }

        $rows[] = new SheetRow([$this->t('statement.surplus'), new Euro($statement->surplusCents())], true);
        $rows[] = new SheetRow([]);
        $rows[] = new SheetRow([$this->t('statement.transfers')], true);
        $rows[] = new SheetRow([$this->t('statement.transfers_text')]);
        if ($statement->transfers === []) {
            $rows[] = new SheetRow([$this->t('statement.no_transfers')]);
        } else {
            foreach ($statement->transfers as $line) {
                $rows[] = new SheetRow([$line->label, new Euro($line->cents), $line->date]);
            }
            $rows[] = new SheetRow([$this->t('statement.transfers_sum'), new Euro($statement->transferCents())], true);
        }

        if ($statement->accounts !== []) {
            $rows[] = new SheetRow([]);
            $rows[] = new SheetRow([$this->t('statement.accounts')], true);
            $rows[] = new SheetRow([$this->t('statement.accounts_text')]);
            $rows[] = new SheetRow(array_map($this->t(...), ['statement.account', 'statement.opening', 'statement.account_income', 'statement.account_expenses', 'statement.account_transfers', 'statement.closing']), true);
            foreach ($statement->accounts as $account) {
                $rows[] = new SheetRow([$account->name, new Euro($account->openingCents), new Euro($account->incomeCents), new Euro($account->expenseCents), new Euro($account->transferCents), new Euro($account->closingCents)]);
            }
        }

        return $this->writer->writeRows('EÜR', $rows, [1 => 40.0, 2 => 18.0, 3 => 12.0, 4 => 18.0, 5 => 18.0, 6 => 18.0]);
    }

    /** @param array<string, scalar> $parameters */
    private function t(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, 'finance');
    }
}
