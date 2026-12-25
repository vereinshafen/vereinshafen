<?php

namespace Vereinshafen\Core\Security;

use Symfony\Component\HttpKernel\CacheWarmer\CacheWarmerInterface;
use Symfony\Component\Routing\RouterInterface;

/** Writes the names of the routes with `public: true` and of those with `login_only: true` to the cache directory, one file each. */
final class PublicRoutesCacheWarmer implements CacheWarmerInterface
{
    public function __construct(private readonly RouterInterface $router)
    {
    }

    /** @param string $option the route option: `public` or `login_only` */
    public static function file(string $cacheDir, string $option = 'public'): string
    {
        return $cacheDir . '/vereinshafen_' . $option . '_routes.php';
    }

    /**
     * @param string $option the route option: `public` or `login_only`
     *
     * @return array<string, true>
     */
    public static function collect(RouterInterface $router, string $option = 'public'): array
    {
        $names = [];
        foreach ($router->getRouteCollection()->all() as $name => $route) {
            if ($route->getOption($option) === true) {
                $names[$name] = true;
            }
        }

        return $names;
    }

    public function isOptional(): bool
    {
        return false;
    }

    public function warmUp(string $cacheDir, ?string $buildDir = null): array
    {
        foreach (['public', 'login_only'] as $option) {
            file_put_contents(self::file($cacheDir, $option), '<?php return ' . var_export(self::collect($this->router, $option), true) . ';');
        }

        return [];
    }
}
