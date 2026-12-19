<?php

namespace Vereinshafen\Core\Tests\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\RouterInterface;
use Vereinshafen\Core\Security\PublicRouteMatcher;

final class PublicRouteMatcherTest extends KernelTestCase
{
    private const string EVERY_PUBLIC_ROUTE = '%every route with public: true%';
    private const string EVERY_OTHER_ROUTE = '%every route without public: true%';

    /**
     * @return iterable<string, array{string|null, bool}>
     */
    public static function requests(): iterable
    {
        yield 'core_login' => ['core_login', true];
        yield 'core_setup' => ['core_setup', true];
        yield 'a route with option public: true' => [self::EVERY_PUBLIC_ROUTE, true];
        yield 'a route without the option' => [self::EVERY_OTHER_ROUTE, false];
        yield 'a request without a matched route' => [null, false];
    }

    #[Test]
    #[DataProvider('requests')]
    public function AUTH_03_OnlyPublicRoutesPass(?string $route, bool $passes): void
    {
        self::bootKernel();
        $container = self::getContainer();
        /** @var PublicRouteMatcher $matcher */
        $matcher = $container->get(PublicRouteMatcher::class);
        /** @var RouterInterface $router */
        $router = $container->get('router');

        $routes = match ($route) {
            self::EVERY_PUBLIC_ROUTE, self::EVERY_OTHER_ROUTE => array_keys(array_filter(
                $router->getRouteCollection()->all(),
                static fn ($candidate): bool => (true === $candidate->getOption('public')) === (self::EVERY_PUBLIC_ROUTE === $route),
            )),
            default => [$route],
        };
        self::assertNotEmpty($routes, 'The application has no such route.');

        foreach ($routes as $name) {
            $request = Request::create('/');
            if (null !== $name) {
                $request->attributes->set('_route', $name);
            }

            self::assertSame($passes, $matcher->matches($request), \sprintf('Route %s', $name ?? '(none)'));
        }
    }
}
