<?php

namespace Vereinshafen\Core\Listing;

use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

final class ListRegistry
{
    public function __construct(
        #[AutowireLocator('vereinshafen.list', defaultIndexMethod: 'name')]
        private readonly ContainerInterface $lists,
    ) {
    }

    /** @throws ListNotFoundException */
    public function get(string $name): ListProviderInterface
    {
        if (!$this->lists->has($name)) {
            throw new ListNotFoundException(sprintf('No list "%s" is registered.', $name));
        }
        $list = $this->lists->get($name);
        assert($list instanceof ListProviderInterface);

        return $list;
    }
}
