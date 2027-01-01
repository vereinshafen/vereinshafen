<?php

namespace Vereinshafen\User;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Vereinshafen\User\Api\RightProviderInterface;
use Vereinshafen\User\Entity\User;

/**
 * The only place that decides on a right. It supports only the names of registered rights,
 * so an unknown right is refused for everybody. For now only the administrator has rights.
 *
 * @extends Voter<string, mixed>
 */
final class RightVoter extends Voter
{
    /** @var list<string>|null */
    private ?array $names = null;

    /** @param iterable<RightProviderInterface> $providers */
    public function __construct(
        #[AutowireIterator(RightProviderInterface::class)]
        private readonly iterable $providers
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, $this->names(), true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        return $user instanceof User && $user->isAdministrator();
    }

    /** @return list<string> */
    private function names(): array
    {
        if ($this->names === null) {
            $this->names = [];
            foreach ($this->providers as $provider) {
                foreach ($provider->rights() as $right) {
                    $this->names[] = $right->name;
                }
            }
        }

        return $this->names;
    }
}
