<?php

namespace Vereinshafen\User;

use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\User\Api\RightProviderInterface;
use Vereinshafen\User\Model\Right;

/** Brings the right to manage users and roles. */
final class UserRights implements RightProviderInterface
{
    public function rights(): array
    {
        return [new Right('app.users', new TranslatableMessage('user.right'))];
    }
}
