<?php

namespace Vereinshafen\Finance;

use Vereinshafen\Core\Menu\MenuContributorInterface;
use Vereinshafen\Core\Menu\MenuItem;

final class FinanceMenu implements MenuContributorInterface
{
    public function items(): iterable
    {
        yield new MenuItem('menu', 'finance', 'finance_index', 'cash', right: FinanceModule::READ, children: [
            new MenuItem('account.title', 'finance', 'finance_account_index', '', right: FinanceModule::READ),
            new MenuItem('import.title', 'finance', 'finance_import', '', right: FinanceModule::BOOK),
            new MenuItem('statement.title', 'finance', 'finance_statement', '', right: FinanceModule::READ),
            new MenuItem('year.title', 'finance', 'finance_year_index', '', right: FinanceModule::CLOSE),
            new MenuItem('category.title', 'finance', 'finance_category_index', '', right: FinanceModule::CONFIGURE),
            new MenuItem('sphere.title', 'finance', 'finance_spheres', '', right: FinanceModule::CONFIGURE),
        ]);
    }
}
