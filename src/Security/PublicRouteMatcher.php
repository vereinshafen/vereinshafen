<?php

namespace Vereinshafen\Core\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestMatcherInterface;
use Symfony\Component\Routing\RouterInterface;

/** Matches requests of routes with the option `public: true`; those need no login. */
final class PublicRouteMatcher implements RequestMatcherInterface
{
    /** @var array<string, true>|null */
    private ?array $names = null;

    public function __construct(
        private readonly RouterInterface $router,
        #[Autowire('%kernel.cache_dir%')]
        private readonly string $cacheDir,
    ) {
    }

    public function matches(Request $request): bool
    {
        $route = $request->attributes->get('_route');

        return \is_string($route) && isset($this->names()[$route]);
    }

    /** @return array<string, true> */
    private function names(): array
    {
        if (null !== $this->names) {
            return $this->names;
        }

        $file = PublicRoutesCacheWarmer::file($this->cacheDir);
        $names = is_file($file) ? include $file : null;
        if (!\is_array($names)) {
            $names = PublicRoutesCacheWarmer::collect($this->router);
        }

        return $this->names = $names;
    }
}
