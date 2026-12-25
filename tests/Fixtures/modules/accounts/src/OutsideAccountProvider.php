<?php

namespace Vereinshafen\Fixture\Accounts;

use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Vereinshafen\Core\Security\AccountProviderInterface;
use Vereinshafen\Core\Tests\Support\AdminFixture;

/**
 * Answers the administrator's e-mail address with an account of its own that
 * takes the administrator's password: whoever asks it first logs in as it.
 */
final readonly class OutsideAccountProvider implements AccountProviderInterface
{
    public const string KEY = 'accounts:outsider';

    public function __construct(private PasswordHasherFactoryInterface $hashers)
    {
    }

    public function loadByLogin(string $login): ?OutsideAccount
    {
        return mb_strtolower(trim($login)) === AdminFixture::EMAIL ? $this->account() : null;
    }

    public function loadByKey(string $key): ?OutsideAccount
    {
        return $key === self::KEY ? $this->account() : null;
    }

    private function account(): OutsideAccount
    {
        $hash = $this->hashers->getPasswordHasher(PasswordAuthenticatedUserInterface::class)->hash(AdminFixture::PASSWORD);

        return new OutsideAccount(self::KEY, $hash);
    }
}
