<?php

namespace Vereinshafen\Settings;

use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\User\Api\RightProviderInterface;
use Vereinshafen\User\Model\Right;

/** Brings the right to manage the settings and the modules. */
final class SettingsRights implements RightProviderInterface
{
    public function rights(): array
    {
        return [new Right('app.settings', new TranslatableMessage('right.app.settings'))];
    }
}
