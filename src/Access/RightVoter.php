<?php

namespace Vereinshafen\Access;

use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Vereinshafen\Access\Repository\RoleGrantRepository;
use Vereinshafen\User\Entity\User;

/**
 * The only place that decides on a right. It supports only the names of registered rights,
 * so an unknown right is refused for everybody. The administrator holds every registered right, anyone else
 * the rights of the names in his roles.
 *
 * @extends Voter<string, mixed>
 */
final class RightVoter extends Voter
{
    public function __construct(
        private readonly Rights $rights,
        private readonly RoleGrantRepository $grants
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, $this->rights->names(), true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User) {
            return false;
        }
        if ($user->isAdministrator()) {
            return true;
        }

        foreach ($this->grants->rolesOf($user) as $role) {
            if (in_array($attribute, $role->getRights(), true)) {
                return true;
            }
        }

        return false;
    }
}
