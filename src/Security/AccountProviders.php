<?php

namespace Vereinshafen\Core\Security;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/** The account providers in the order they are asked: the administrator's always first (IAM-07, SEC-17). */
final readonly class AccountProviders
{
    /** @param iterable<AccountProviderInterface> $others tag vereinshafen.account_provider */
    public function __construct(
        private AdminAccountProvider $administrator,
        #[AutowireIterator('vereinshafen.account_provider')]
        private iterable $others,
    ) {
    }

    /** @return iterable<AccountProviderInterface> */
    public function all(): iterable
    {
        yield $this->administrator;
        yield from $this->others;
    }
}
