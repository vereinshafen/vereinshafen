<?php

namespace Vereinshafen\Members;

use Vereinshafen\Core\Menu\MenuContributorInterface;
use Vereinshafen\Core\Menu\MenuItem;

final class MembersMenu implements MenuContributorInterface
{
    public function items(): iterable
    {
        yield new MenuItem('menu', 'members', 'members_index', 'users', right: MembersModule::READ);
    }
}
