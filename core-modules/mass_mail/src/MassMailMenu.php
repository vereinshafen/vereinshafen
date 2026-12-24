<?php

namespace Vereinshafen\MassMail;

use Vereinshafen\Core\Menu\MenuContributorInterface;
use Vereinshafen\Core\Menu\MenuItem;

final class MassMailMenu implements MenuContributorInterface
{
    public function items(): iterable
    {
        yield new MenuItem('menu', 'mass_mail', 'mass_mail_index', 'send', right: MassMailModule::SEND, children: [
            new MenuItem('settings.link', 'mass_mail', 'mass_mail_settings', 'send', right: MassMailModule::CONFIGURE),
        ]);
    }
}
