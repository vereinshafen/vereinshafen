<?php

namespace Vereinshafen\Fixture\TestNotes;

use Vereinshafen\Core\Menu\MenuContributorInterface;
use Vereinshafen\Core\Menu\MenuItem;

final class TestnotesMenu implements MenuContributorInterface
{
    public function items(): iterable
    {
        yield new MenuItem('menu', 'testnotes', 'testnotes_index', 'inbox', right: TestnotesModule::USE);
    }
}
