<?php

namespace Vereinshafen\Settings;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;
use Vereinshafen\Access\Api\RightProviderInterface;
use Vereinshafen\Access\Model\Right;

/** Brings the right to manage the settings and the modules. */
#[AsTaggedItem(priority: -1000)]
final class SettingsRights implements RightProviderInterface
{
    public function rights(): array
    {
        return [
            new Right(
                'app.settings',
                new TranslatableMessage('settings.right'),
                new TranslatableMessage('settings.right_help')
            )
        ];
    }

    public function heading(): TranslatableInterface
    {
        return new TranslatableMessage('access.group.administration');
    }
}
