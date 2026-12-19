<?php

namespace Vereinshafen\Fixture\Alpha;

use Vereinshafen\Core\Menu\MenuContributorInterface;
use Vereinshafen\Core\Menu\MenuItem;

final class AlphaMenu implements MenuContributorInterface
{
    public function items(): iterable
    {
        yield new MenuItem('menu', 'alpha', 'alpha_index', 'inbox', right: AlphaModule::USE);
    }
}
