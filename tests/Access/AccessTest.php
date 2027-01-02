<?php

namespace Vereinshafen\Tests\Access;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouterInterface;
use Vereinshafen\Tests\LoggedIn;
use Vereinshafen\Tests\ModulesDirectory;

final class AccessTest extends WebTestCase
{
    use LoggedIn;
    use ModulesDirectory;

    public function testSEC_02_EveryPageClosedWithoutLogin(): void
    {
        $client = self::clientWithoutUser();
        self::createUser('user@example.org', false, self::PASSWORD);

        $paths = [];
        foreach (self::routes() as $name => $route) {
            $isGetPage = $route->getMethods() === [] || in_array('GET', $route->getMethods(), true);
            $hasParameters = $route->compile()->getPathVariables() !== [];
            // The logout of the firewall refuses a request without its token, logged out or not, with 403.
            $isPublic = in_array($route->getPath(), ['/login', '/password/forgotten', '/password/new'], true);
            $isOpen = $isPublic || $name === '_logout_main';
            if ($isGetPage && !$hasParameters && !$isOpen) {
                $paths[$name] = $route->getPath();
            }
        }
        self::assertNotEmpty($paths);

        foreach ($paths as $name => $path) {
            $client->request('GET', $path);
            self::assertResponseRedirects('/login', null, 'Route ' . $name . ' (' . $path . ')');
        }
    }

    public function testSEC_02_PageNamingNobodyClosed(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');
        $client = self::administratorClient();

        $client->request('GET', '/fixture/nobody');

        self::assertResponseStatusCodeSame(403);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function pagesForEverybodyAndEveryUser(): array
    {
        return [
            'everybody, logged out' => ['/fixture/public', false],
            'every user, without any right' => ['/fixture/user', true]
        ];
    }

    #[DataProvider('pagesForEverybodyAndEveryUser')]
    public function testSEC_02_EverybodyAndEveryUser(string $path, bool $loggedIn): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');
        $client = $loggedIn ? self::userClient() : self::clientWithoutUser();

        $client->request('GET', $path);

        self::assertResponseIsSuccessful();
    }

    public function testROLE_09_TwoRightsClosed(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');
        $client = self::administratorClient();

        $client->request('GET', '/fixture/two-rights');

        self::assertResponseStatusCodeSame(403);
    }

    public function testROLE_09_UnknownRightClosed(): void
    {
        self::copyModule('fixture-v1');
        self::enableModules('fixture');
        $client = self::administratorClient();

        $client->request('GET', '/fixture/unknown-right');

        self::assertResponseStatusCodeSame(403);
    }

    public function testROLE_10_SettingsAndModulesNeedRight(): void
    {
        $client = self::userClient();
        $router = self::getContainer()->get(RouterInterface::class);

        $requests = 0;
        foreach (self::routes() as $name => $route) {
            if (!str_starts_with($route->getPath(), '/settings')) {
                continue;
            }
            $parameters = array_fill_keys($route->compile()->getPathVariables(), '1');
            $method = $route->getMethods()[0] ?? 'GET';
            $client->request($method, $router->generate($name, $parameters));
            self::assertResponseStatusCodeSame(403, $method . ' ' . $route->getPath());
            ++$requests;
        }
        self::assertGreaterThan(0, $requests);

        // A second login on the same client needs a new session cookie.
        $client->getCookieJar()->expire('PHPSESSID');
        $client->loginUser(self::createUser('admin@example.org', true, self::PASSWORD));
        foreach (['/settings', '/settings/modules'] as $path) {
            $client->request('GET', $path);
            self::assertResponseIsSuccessful($path);
        }
    }

    public function testROLE_02_RightWithoutAreaOnlyEverywhere(): void
    {
        $client = self::clientWithoutUser();
        $user = self::createUser('jugendleitung@example.org', false, self::PASSWORD);
        $role = self::createRole('Benutzer', ['app.users']);
        self::grantRole($role, $user, self::createArea('Jugend'));
        $client->loginUser($user);

        $client->request('GET', '/users');
        self::assertResponseStatusCodeSame(403);

        self::grantRole($role, $user);
        $client->request('GET', '/users');
        self::assertResponseIsSuccessful();
    }

    public function testUI_25_SentenceForMissingRight(): void
    {
        $client = self::clientWithoutUser(['debug' => false]);
        $client->loginUser(self::createUser('user@example.org', false, self::PASSWORD));

        $client->request('GET', '/settings');

        self::assertResponseStatusCodeSame(403);
        self::assertSelectorTextContains('body', 'Für diese Seite fehlt dir das Recht.');
    }

    /**
     * The routes the router of the core lists: the test enables no module.
     *
     * @return array<string, Route>
     */
    private static function routes(): array
    {
        return self::getContainer()->get(RouterInterface::class)->getRouteCollection()->all();
    }
}
