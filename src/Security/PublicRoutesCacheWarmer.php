<?php

namespace Vereinshafen\Core\Security;

use Symfony\Component\HttpKernel\CacheWarmer\CacheWarmerInterface;
use Symfony\Component\Routing\RouterInterface;

/** Writes the names of the routes with `public: true` to the cache directory. */
final class PublicRoutesCacheWarmer implements CacheWarmerInterface
{
    public function __construct(private readonly RouterInterface $router)
    {
    }

    public static function file(string $cacheDir): string
    {
        return $cacheDir . '/vereinshafen_public_routes.php';
    }

    /** @return array<string, true> */
    public static function collect(RouterInterface $router): array
    {
        $names = [];
        foreach ($router->getRouteCollection()->all() as $name => $route) {
            if ($route->getOption('public') === true) {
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
        $file = self::file($cacheDir);
        file_put_contents($file, '<?php return ' . var_export(self::collect($this->router), true) . ';');

        return [];
    }
}
