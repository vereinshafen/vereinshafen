<?php

namespace Vereinshafen\Grant;

use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Vereinshafen\User\Entity\User;

/**
 * Gives the right app.users to user@example.org, who is not the administrator.
 *
 * @extends Voter<string, mixed>
 */
final class UsersRightVoter extends Voter
{
    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === 'app.users';
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        return $user instanceof User && $user->getEmail() === 'user@example.org';
    }
}
