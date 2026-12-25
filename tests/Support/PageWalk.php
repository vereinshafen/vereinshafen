<?php

namespace Vereinshafen\Core\Tests\Support;

use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use ReflectionClass;
use ReflectionProperty;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouterInterface;
use Symfony\UX\TwigComponent\ComponentFactory;
use Vereinshafen\Core\Access\LoginOnly;
use Vereinshafen\Core\Access\NoRightNamedException;
use Vereinshafen\Core\Security\Admin;

/**
 * Walks the pages and Live Components of the running application as a
 * visitor, as an account that holds only the login right and as the
 * administrator, and names what does not say who may reach it (SEC-07).
 *
 * A request counts as reached when it passes every check of access up to its
 * controller; the controller itself is not run, so the walk changes nothing.
 * A module in a repository of its own runs it over its own pages:
 *
 *     $findings = (new PageWalk($client))->findings(['mymodule_public' => 'the reason'], 'mymodule_');
 *     self::assertSame([], $findings);
 */
final class PageWalk
{
    public const string NAMES_NO_RIGHT = 'names no right';
    public const string PUBLIC_NOT_NAMED = 'public but not named';
    public const string LOGIN_ALONE = 'reached with the login alone but not login_only';

    /** A few values per requirement of a path parameter; one of them reached every route of the core. */
    private const array PARAMETER_VALUES = ['999999', 'x', 'abc', 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa', '00000000000000000000000000000000'];

    private const string COMPONENT_ROUTE = 'ux_live_component';
    private const string LOGIN_RIGHT = 'login.login';

    private bool $reached = false;
    private bool $noRightNamed = false;

    public function __construct(private readonly KernelBrowser $client)
    {
    }

    /**
     * Walks every route of the running router (path parameters filled with the
     * first of PARAMETER_VALUES its requirement allows, once per method it
     * answers) and every registered Live Component.
     *
     * @param array<string, string> $publicPages route name => reason
     * @param string|null           $routePrefix only routes whose name starts with it, and the Live Components whose
     *                                           name does in snake case ("Careless:Open" is "careless_open")
     *
     * @return list<string> findings "<route or component>: <kind>", kind one of NAMES_NO_RIGHT, PUBLIC_NOT_NAMED, LOGIN_ALONE
     */
    public function findings(array $publicPages, ?string $routePrefix = null): array
    {
        $this->client->disableReboot();
        $container = $this->client->getContainer();
        $admin = $this->administrator();
        $loginAlone = $this->loginAloneAccount();

        $targets = [...$this->routes($routePrefix), ...$this->components($routePrefix)];

        $dispatcher = $container->get('event_dispatcher');
        if (!$dispatcher instanceof EventDispatcherInterface) {
            throw new LogicException('The application has no event dispatcher.');
        }
        $passed = function (ControllerArgumentsEvent $event): void {
            if ($event->isMainRequest()) {
                $this->reached = true;
                // The walk only asks whether the request gets this far; the page itself is not run.
                $event->setController(static fn(): Response => new Response('walked'));
                $event->setArguments([]);
            }
        };
        $refused = function (ExceptionEvent $event): void {
            if (!$event->isMainRequest()) {
                return;
            }
            for ($error = $event->getThrowable(); $error !== null; $error = $error->getPrevious()) {
                if ($error instanceof NoRightNamedException) {
                    $this->noRightNamed = true;
                }
            }
        };
        // After #[IsGranted] (20) and every other check of the controller's attributes.
        $dispatcher->addListener(KernelEvents::CONTROLLER_ARGUMENTS, $passed, -1000);
        $dispatcher->addListener(KernelEvents::EXCEPTION, $refused, 1000);

        $findings = [];
        try {
            foreach ($targets as $target) {
                $name = $target['name'];
                $public = $target['public'] || array_key_exists($name, $publicPages);
                if ($target['public'] && !array_key_exists($name, $publicPages)) {
                    $findings[] = $name . ': ' . self::PUBLIC_NOT_NAMED;
                }
                foreach ($target['requests'] as [$method, $path, $parameters, $headers]) {
                    $this->client->getCookieJar()->clear();
                    if ($this->send($method, $path, $parameters, $headers)[0] && !array_key_exists($name, $publicPages)) {
                        $findings[] = $name . ': ' . self::PUBLIC_NOT_NAMED;
                    }

                    $this->client->loginUser($admin, AdminFixture::FIREWALL);
                    $reached = false;
                    $loginAlone->during($this->client, function () use ($method, $path, $parameters, $headers, &$reached): void {
                        [$reached] = $this->send($method, $path, $parameters, $headers);
                    });
                    if ($reached && !$public && !$target['loginOnly']) {
                        $findings[] = $name . ': ' . self::LOGIN_ALONE;
                    }

                    $this->client->loginUser($admin, AdminFixture::FIREWALL);
                    if ($this->send($method, $path, $parameters, $headers)[1]) {
                        $findings[] = $name . ': ' . self::NAMES_NO_RIGHT;
                    }
                }
            }
        } finally {
            $dispatcher->removeListener(KernelEvents::CONTROLLER_ARGUMENTS, $passed);
            $dispatcher->removeListener(KernelEvents::EXCEPTION, $refused);
            $this->client->getCookieJar()->clear();
            $this->client->enableReboot();
        }

        return array_values(array_unique($findings));
    }

    /**
     * @param array<string, string> $parameters
     * @param array<string, string> $headers
     *
     * @return array{bool, bool} whether the request was reached, whether it was refused for naming no right
     */
    private function send(string $method, string $path, array $parameters, array $headers): array
    {
        $this->reached = false;
        $this->noRightNamed = false;
        $this->client->request($method, $path, $parameters, [], $headers);

        return [$this->reached, $this->noRightNamed];
    }

    /**
     * @return list<array{name: string, public: bool, loginOnly: bool, requests: list<array{string, string, array<string, string>, array<string, string>}>}>
     */
    private function routes(?string $prefix): array
    {
        $router = $this->client->getContainer()->get('router');
        if (!$router instanceof RouterInterface) {
            throw new LogicException('The application has no router.');
        }

        $targets = [];
        foreach ($router->getRouteCollection()->all() as $name => $route) {
            if ($name === self::COMPONENT_ROUTE || ($prefix !== null && !str_starts_with($name, $prefix))) {
                continue;
            }
            $path = $router->generate($name, $this->parameters($name, $route));
            $methods = array_values(array_diff($route->getMethods() ?: ['GET', 'POST'], ['HEAD', 'OPTIONS'])) ?: ['GET'];
            $targets[] = [
                'name' => $name,
                'public' => $route->getOption('public') === true,
                'loginOnly' => $route->getOption('login_only') === true,
                'requests' => array_map(static fn(string $method): array => [$method, $path, [], []], $methods),
            ];
        }

        return $targets;
    }

    /** @return array<string, string> */
    private function parameters(string $name, Route $route): array
    {
        $parameters = [];
        foreach ($route->compile()->getPathVariables() as $variable) {
            if ($route->hasDefault($variable)) {
                continue;
            }
            $requirement = $route->getRequirement($variable) ?? '[^/]++';
            $value = null;
            foreach (self::PARAMETER_VALUES as $candidate) {
                if (preg_match('{^(?:' . $requirement . ')$}Du', $candidate) === 1) {
                    $value = $candidate;
                    break;
                }
            }
            if ($value === null) {
                throw new LogicException(sprintf('The walk has no value for the parameter "%s" of the route "%s" (requirement %s).', $variable, $name, $requirement));
            }
            $parameters[$variable] = $value;
        }

        return $parameters;
    }

    /**
     * The registered Live Components, each requested on its own under /_components without props.
     *
     * @return list<array{name: string, public: bool, loginOnly: bool, requests: list<array{string, string, array<string, string>, array<string, string>}>}>
     */
    private function components(?string $prefix): array
    {
        $container = $this->client->getContainer();
        $factory = $container->get('ux.twig_component.component_factory');
        $router = $container->get('router');
        if (!$factory instanceof ComponentFactory || !$router instanceof RouterInterface) {
            throw new LogicException('The application has no Live Components.');
        }
        // What the library collected at the build of the container: component name => its configuration.
        $config = (new ReflectionProperty(ComponentFactory::class, 'config'))->getValue($factory);
        if (!is_array($config)) {
            throw new LogicException('The registered components cannot be read.');
        }

        $targets = [];
        foreach ($config as $name => $entry) {
            $name = (string) $name;
            if (!is_array($entry) || ($entry['live'] ?? false) !== true) {
                continue;
            }
            if ($prefix !== null && !str_starts_with(self::snakeCase($name), $prefix)) {
                continue;
            }
            $class = $factory->metadataFor($name)->getClass();
            $targets[] = [
                'name' => $name,
                'public' => false,
                'loginOnly' => class_exists($class) && (new ReflectionClass($class))->getAttributes(LoginOnly::class) !== [],
                'requests' => [[
                    'POST',
                    $router->generate(self::COMPONENT_ROUTE, ['_live_component' => $name]),
                    ['data' => '{"props":{}}'],
                    ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'application/vnd.live-component+html'],
                ]],
            ];
        }

        return $targets;
    }

    /** "MassMail:LatestList" is "mass_mail_latestlist": the namespace of the name in snake case, as the route names of its module. */
    private static function snakeCase(string $component): string
    {
        [$namespace, $rest] = str_contains($component, ':') ? explode(':', $component, 2) : [$component, ''];

        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $namespace) . '_' . $rest);
    }

    private function administrator(): Admin
    {
        $entityManager = $this->client->getContainer()->get(EntityManagerInterface::class);
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new LogicException('The application has no entity manager.');
        }

        return $entityManager->getRepository(Admin::class)->findOneBy([]) ?? AdminFixture::create($this->client);
    }

    /** An account that holds a role with only the login right, everywhere. */
    private function loginAloneAccount(): TestPrincipal
    {
        $container = $this->client->getContainer();
        $account = new TestPrincipal('member:999999999');
        $role = AccessFixture::role($container, 'Seitenrundgang ' . bin2hex(random_bytes(4)), [self::LOGIN_RIGHT]);
        AccessFixture::grant($container, $role, $account->key(), null);

        return $account;
    }
}
