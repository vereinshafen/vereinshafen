<?php

namespace Vereinshafen\Mail;

use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Layout\Api\MenuProviderInterface;
use Vereinshafen\Layout\Model\MenuItem;

final class MailMenu implements MenuProviderInterface
{
    public function menuItems(): array
    {
        return [new MenuItem(new TranslatableMessage('menu.mail'), 'mail_settings')];
    }
}
