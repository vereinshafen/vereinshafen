<?php

namespace Vereinshafen\Core\Security;

use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Only the core and the core modules bring one: the core modules tag it `vereinshafen.account_provider`;
 * AccountProviders asks the administrator's provider first (IAM-07), a provider from outside is refused (SEC-17).
 * Every principal returned also implements UserInterface and PasswordAuthenticatedUserInterface,
 * getUserIdentifier() === key(), getPassword() null while no password is set.
 * A provider that also implements PasswordUpgraderInterface stores upgraded hashes of its principals.
 */
interface AccountProviderInterface
{
    /** The login name as typed (trimmed, compared case-insensitively); null when this provider has no such account. */
    public function loadByLogin(string $login): (PrincipalInterface&UserInterface&PasswordAuthenticatedUserInterface)|null;

    /** The account behind PrincipalInterface::key(); null ends a running session (IAM-06). */
    public function loadByKey(string $key): (PrincipalInterface&UserInterface&PasswordAuthenticatedUserInterface)|null;
}
