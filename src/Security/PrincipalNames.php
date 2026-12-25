<?php

namespace Vereinshafen\Core\Security;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Vereinshafen\Core\Access\SystemPrincipal;

/** Display names behind PrincipalInterface::key(), asked of the account providers. */
#[Autoconfigure(public: true)]
final class PrincipalNames
{
    public function __construct(
        private readonly AccountProviders $providers,
    ) {
    }

    /** The display name behind PrincipalInterface::key(); the key itself when nobody has it. */
    public function of(string $key): string
    {
        if ($key === SystemPrincipal::KEY) {
            return (new SystemPrincipal())->displayName();
        }
        foreach ($this->providers->all() as $provider) {
            $principal = $provider->loadByKey($key);
            if ($principal !== null) {
                return $principal->displayName();
            }
        }

        return $key;
    }
}
