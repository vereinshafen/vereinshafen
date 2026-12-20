<?php

namespace Vereinshafen\Finance;

use Vereinshafen\Core\Menu\MenuContributorInterface;
use Vereinshafen\Core\Menu\MenuItem;

final class FinanceMenu implements MenuContributorInterface
{
    public function items(): iterable
    {
        yield new MenuItem('menu', 'finance', 'finance_index', 'cash', right: FinanceModule::READ);
    }
}
