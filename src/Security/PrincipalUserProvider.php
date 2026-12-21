<?php

namespace Vereinshafen\Core\Security;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * The one user provider of the firewall `main`: logs in through the account providers in order of
 * their priority and reloads a session's user by key.
 *
 * @implements UserProviderInterface<UserInterface>
 */
final class PrincipalUserProvider implements UserProviderInterface, PasswordUpgraderInterface
{
    /** @param iterable<AccountProviderInterface> $providers */
    public function __construct(
        #[AutowireIterator('vereinshafen.account_provider')]
        private readonly iterable $providers,
    ) {
    }

    /** Called with the login name typed into the form. */
    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        foreach ($this->providers as $provider) {
            $user = $provider->loadByLogin($identifier);
            if ($user !== null) {
                return $user;
            }
        }

        throw new UserNotFoundException();
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$user instanceof PrincipalInterface) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }
        foreach ($this->providers as $provider) {
            $fresh = $provider->loadByKey($user->key());
            if ($fresh !== null) {
                return $fresh;
            }
        }

        throw new UserNotFoundException();
    }

    public function supportsClass(string $class): bool
    {
        return is_subclass_of($class, PrincipalInterface::class);
    }

    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof PrincipalInterface) {
            return;
        }
        foreach ($this->providers as $provider) {
            if ($provider->loadByKey($user->key()) !== null) {
                if ($provider instanceof PasswordUpgraderInterface) {
                    $provider->upgradePassword($user, $newHashedPassword);
                }

                return;
            }
        }
    }
}
