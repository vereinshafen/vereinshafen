<?php

namespace Vereinshafen\Core\Security;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Tagged `vereinshafen.account_provider` (autoconfigured), asked in order of the tag priority;
 * the administrator's provider has the highest priority (IAM-07).
 * Every principal returned also implements UserInterface and PasswordAuthenticatedUserInterface,
 * getUserIdentifier() === key(), getPassword() null while no password is set.
 * A provider that also implements PasswordUpgraderInterface stores upgraded hashes of its principals.
 */
#[AutoconfigureTag('vereinshafen.account_provider')]
interface AccountProviderInterface
{
    /** The login name as typed (trimmed, compared case-insensitively); null when this provider has no such account. */
    public function loadByLogin(string $login): (PrincipalInterface&UserInterface&PasswordAuthenticatedUserInterface)|null;

    /** The account behind PrincipalInterface::key(); null ends a running session (IAM-06). */
    public function loadByKey(string $key): (PrincipalInterface&UserInterface&PasswordAuthenticatedUserInterface)|null;
}
