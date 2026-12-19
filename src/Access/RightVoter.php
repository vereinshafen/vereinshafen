<?php

namespace Vereinshafen\Core\Access;

use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Security\PrincipalInterface;

/**
 * Votes on every registered right key; the subject is null or an Area.
 *
 * @extends Voter<string, Area|null>
 */
final class RightVoter extends Voter
{
    public function __construct(
        private readonly RightRegistry $registry,
        private readonly AccessControl $access,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return ($subject === null || $subject instanceof Area) && $this->registry->has($attribute);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof PrincipalInterface) {
            return false;
        }

        return $this->access->allows($user, $attribute, $subject?->getId());
    }
}
