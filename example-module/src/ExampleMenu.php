<?php

namespace Vereinshafen\Example;

use Vereinshafen\Core\Menu\MenuContributorInterface;
use Vereinshafen\Core\Menu\MenuItem;

final class ExampleMenu implements MenuContributorInterface
{
    public function items(): iterable
    {
        yield new MenuItem('menu', 'example', 'example_index', 'inbox', right: ExampleModule::USE);
    }
}
