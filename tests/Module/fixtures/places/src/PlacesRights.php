<?php

namespace Vereinshafen\Ablage;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;
use Vereinshafen\Access\Api\RightProviderInterface;
use Vereinshafen\Access\Model\Right;

final class PlacesRights implements RightProviderInterface
{
    public function rights(): array
    {
        return [new Right('places.view', new TranslatableMessage('right.view', domain: 'places'), perArea: true)];
    }

    public function heading(): TranslatableInterface
    {
        return new TranslatableMessage('right.heading', domain: 'places');
    }
}
