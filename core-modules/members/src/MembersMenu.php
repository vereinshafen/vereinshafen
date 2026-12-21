<?php

namespace Vereinshafen\Members;

use Vereinshafen\Core\Menu\MenuContributorInterface;
use Vereinshafen\Core\Menu\MenuItem;
use Vereinshafen\Members\SelfService\SelfServiceAccess;

final class MembersMenu implements MenuContributorInterface
{
    public function __construct(private readonly SelfServiceAccess $selfService)
    {
    }

    public function items(): iterable
    {
        yield new MenuItem('menu', 'members', 'members_index', 'users', right: MembersModule::READ);
        if ($this->selfService->memberId() !== null) {
            yield new MenuItem('self_service.entry', 'members', 'members_me', 'user-circle');
        }
    }
}
