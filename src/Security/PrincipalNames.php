<?php

namespace Vereinshafen\Core\Security;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** Display names behind PrincipalInterface::key(), asked of the account providers. */
#[Autoconfigure(public: true)]
final class PrincipalNames
{
    /** @param iterable<AccountProviderInterface> $providers */
    public function __construct(
        #[AutowireIterator('vereinshafen.account_provider')]
        private readonly iterable $providers,
    ) {
    }

    /** The display name behind PrincipalInterface::key(); the key itself when nobody has it. */
    public function of(string $key): string
    {
        foreach ($this->providers as $provider) {
            $principal = $provider->loadByKey($key);
            if ($principal !== null) {
                return $principal->displayName();
            }
        }

        return $key;
    }
}
