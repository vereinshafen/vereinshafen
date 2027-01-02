<?php

namespace Vereinshafen\User;

use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Vereinshafen\User\Entity\User;

final class UserChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
    }

    /**
     * Runs after the password was checked, so the message shows only with the right password.
     */
    public function checkPostAuth(UserInterface $user): void
    {
        if ($user instanceof User && $user->isLocked()) {
            throw new CustomUserMessageAccountStatusException('user.locked');
        }
    }
}
