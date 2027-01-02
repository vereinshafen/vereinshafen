<?php

namespace Vereinshafen\User;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;
use Vereinshafen\Access\Api\RightProviderInterface;
use Vereinshafen\Access\Model\Right;

/** Brings the right to manage users and roles. */
#[AsTaggedItem(priority: -900)]
final class UserRights implements RightProviderInterface
{
    public function rights(): array
    {
        return [
            new Right(
                'app.users',
                new TranslatableMessage('user.right'),
                new TranslatableMessage('user.right_help')
            )
        ];
    }

    public function heading(): TranslatableInterface
    {
        return new TranslatableMessage('access.group.administration');
    }
}
