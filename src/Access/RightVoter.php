<?php

namespace Vereinshafen\Access;

use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Contracts\Service\ResetInterface;
use Vereinshafen\Access\Entity\RoleGrant;
use Vereinshafen\Access\Repository\RoleGrantRepository;
use Vereinshafen\Area\Api\BelongsToAreaInterface;
use Vereinshafen\Area\Entity\Area;
use Vereinshafen\User\Entity\User;

/**
 * The only place that decides on a right. It supports only the names of registered rights,
 * so an unknown right is refused for everybody. The administrator holds every registered right. For anyone else
 * a grant counts when its role carries the right and it holds everywhere, or the right is per area and the grant
 * holds in the area of the subject. Without a subject any area will do; a subject outside every area
 * (anything but an Area or a BelongsToAreaInterface) is only reached by grants everywhere.
 *
 * The grants of a user are read once per request.
 *
 * @extends Voter<string, mixed>
 */
final class RightVoter extends Voter implements ResetInterface
{
    /** @var array<int, list<RoleGrant>> by the id of the user */
    private array $grantsOfUser = [];

    public function __construct(
        private readonly Rights $rights,
        private readonly RoleGrantRepository $grants
    ) {
    }

    public function reset(): void
    {
        $this->grantsOfUser = [];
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

        $perArea = $this->isPerArea($attribute);
        $area = $subject instanceof BelongsToAreaInterface ? $subject->getArea() : $subject;
        $userId = (int) $user->getId();
        $this->grantsOfUser[$userId] ??= $this->grants->grantsOf($user);
        foreach ($this->grantsOfUser[$userId] as $grant) {
            if (!in_array($attribute, $grant->getRole()->getRights(), true)) {
                continue;
            }
            if ($grant->getArea() === null || $perArea && ($subject === null || $grant->getArea() === $area)) {
                return true;
            }
        }

        return false;
    }

    private function isPerArea(string $name): bool
    {
        foreach ($this->rights->all() as $right) {
            if ($right->name === $name) {
                return $right->perArea;
            }
        }

        return false;
    }
}
