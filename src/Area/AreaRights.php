<?php

namespace Vereinshafen\Area;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;
use Vereinshafen\Access\Api\RightProviderInterface;
use Vereinshafen\Access\Model\Right;

/** Brings the right to manage the areas. */
#[AsTaggedItem(priority: -950)]
final class AreaRights implements RightProviderInterface
{
    public function rights(): array
    {
        return [new Right('app.areas', new TranslatableMessage('area.right'))];
    }

    public function heading(): TranslatableInterface
    {
        return new TranslatableMessage('access.group.administration');
    }
}
