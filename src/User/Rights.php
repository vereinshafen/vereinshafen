<?php

namespace Vereinshafen\User;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Vereinshafen\User\Api\RightProviderInterface;
use Vereinshafen\User\Model\Right;

/** The rights registered at the moment, collected once from every provider. */
final class Rights
{
    /** @var list<Right>|null */
    private ?array $rights = null;

    /** @param iterable<RightProviderInterface> $providers */
    public function __construct(
        #[AutowireIterator(RightProviderInterface::class)]
        private readonly iterable $providers
    ) {
    }

    /** @return list<Right> those of the core first, then those of the enabled modules, each in its provider's order */
    public function all(): array
    {
        if ($this->rights === null) {
            $this->rights = [];
            foreach ($this->providers as $provider) {
                foreach ($provider->rights() as $right) {
                    $this->rights[] = $right;
                }
            }
        }

        return $this->rights;
    }

    /** @return list<string> the names of all() */
    public function names(): array
    {
        return array_map(static fn (Right $right) => $right->name, $this->all());
    }
}
