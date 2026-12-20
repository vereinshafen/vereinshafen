<?php

namespace Vereinshafen\Core\Security;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;

/** Display names behind PrincipalInterface::key(); phase 16 adds the members' accounts. */
#[Autoconfigure(public: true)]
final class PrincipalNames
{
    public function __construct(private readonly AdminRepository $admins)
    {
    }

    /** The display name behind PrincipalInterface::key(); the key itself when nobody has it. */
    public function of(string $key): string
    {
        if ($key === 'admin') {
            return $this->admins->find(1)?->displayName() ?? $key;
        }

        return $key;
    }
}
