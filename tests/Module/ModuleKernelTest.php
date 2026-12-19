<?php

namespace Vereinshafen\Core\Tests\Module;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Routing\RouterInterface;
use Vereinshafen\Core\Access\RightRegistry;
use Vereinshafen\Core\Tests\Support\AdminFixture;
use Vereinshafen\Core\Tests\Support\ModuleTestCase;
use Vereinshafen\Core\Tests\Support\TestKernel;
use Vereinshafen\Fixture\Alpha\AlphaBundle;

final class ModuleKernelTest extends ModuleTestCase
{
    private const string MENU_ENTRY = '#sidebar-menu a[href="/alpha"]';

    #[Test]
    public function MOD_01_BundleIsNotLoadedTwice(): void
    {
        self::install(on: ['alpha']);
        self::assertSame(1, self::loadedAlphaBundles(), 'Switched on, the listed bundle is not loaded exactly once.');

        self::install(on: [], off: ['alpha']);
        self::assertSame(0, self::loadedAlphaBundles(), 'Switched off, the listed bundle is loaded.');
    }

    #[Test]
    public function MOD_02_OnlySwitchedOnModulesAreThere(): void
    {
        self::install(on: ['alpha']);
        $client = self::createClient();
        $admin = AdminFixture::logIn($client);
        $page = $client->request('GET', '/alpha');
        self::assertResponseStatusCodeSame(200);
        self::assertSame('Alpha-Einträge', $page->filter('h1')->text());
        self::assertTrue(self::rights()->has('alpha.use'), 'The right of the module does not exist.');
        self::assertSame(['alpha_index' => '/alpha', 'alpha_new' => '/alpha/new'], self::alphaRoutes());
        self::assertCount(1, $page->filter(self::MENU_ENTRY), 'The menu entry of the module is missing.');

        self::install(on: [], off: ['alpha']);
        $client = self::createClient();
        $client->loginUser($admin, AdminFixture::FIREWALL);
        $client->request('GET', '/alpha');
        self::assertResponseStatusCodeSame(404);
        $page = $client->request('GET', '/');
        self::assertResponseStatusCodeSame(200);
        self::assertCount(0, $page->filter(self::MENU_ENTRY), 'The menu entry is there although the module is off.');
        self::assertFalse(self::rights()->has('alpha.use'), 'The right is there although the module is off.');
        self::assertSame([], self::alphaRoutes());
    }

    /** How often the bundle of alpha is loaded when it also stands in the bundle list of the application. */
    private static function loadedAlphaBundles(): int
    {
        $kernel = self::createKernel();
        self::assertInstanceOf(TestKernel::class, $kernel);
        $kernel->listBundle(AlphaBundle::class);

        $count = 0;
        foreach ($kernel->registerBundles() as $bundle) {
            $count += $bundle instanceof AlphaBundle ? 1 : 0;
        }

        return $count;
    }

    /** @return array<string, string> name => path of every route to a controller of alpha */
    private static function alphaRoutes(): array
    {
        $router = self::getContainer()->get(RouterInterface::class);
        self::assertInstanceOf(RouterInterface::class, $router);

        $routes = [];
        foreach ($router->getRouteCollection() as $name => $route) {
            $controller = $route->getDefault('_controller');
            if (str_starts_with(is_array($controller) ? $controller[0] : (string) $controller, 'Vereinshafen\Fixture\Alpha\\')) {
                $routes[$name] = $route->getPath();
            }
        }
        ksort($routes);

        return $routes;
    }

    private static function rights(): RightRegistry
    {
        $rights = self::getContainer()->get(RightRegistry::class);
        self::assertInstanceOf(RightRegistry::class, $rights);

        return $rights;
    }
}
