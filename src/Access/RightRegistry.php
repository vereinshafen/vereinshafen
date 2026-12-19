<?php

namespace Vereinshafen\Core\Access;

use LogicException;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

#[Autoconfigure(public: true)]
final class RightRegistry
{
    /** @var array<string, Right>|null */
    private ?array $rights = null;

    /** @param iterable<RightProviderInterface> $providers */
    public function __construct(
        #[AutowireIterator('vereinshafen.right_provider')]
        private readonly iterable $providers,
    ) {
    }

    /**
     * @return list<Right> in provider and declaration order
     *
     * @throws LogicException on a malformed or duplicate key
     */
    public function all(): array
    {
        return array_values($this->load());
    }

    public function get(string $key): ?Right
    {
        return $this->load()[$key] ?? null;
    }

    public function has(string $key): bool
    {
        return isset($this->load()[$key]);
    }

    /** @return array<string, Right> */
    private function load(): array
    {
        if ($this->rights !== null) {
            return $this->rights;
        }

        $rights = [];
        foreach ($this->providers as $provider) {
            foreach ($provider->rights() as $right) {
                if (preg_match('/^[a-z][a-z0-9_]*\.[a-z0-9_.]+$/', $right->key) !== 1) {
                    throw new LogicException(sprintf('The right key "%s" is malformed.', $right->key));
                }
                if (isset($rights[$right->key])) {
                    throw new LogicException(sprintf('The right "%s" is registered twice.', $right->key));
                }
                $rights[$right->key] = $right;
            }
        }

        return $this->rights = $rights;
    }
}
