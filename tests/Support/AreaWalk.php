<?php

namespace Vereinshafen\Core\Tests\Support;

use Doctrine\ORM\EntityManagerInterface;
use DOMElement;
use LogicException;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Vereinshafen\Core\Access\RightRegistry;
use Vereinshafen\Core\Security\Admin;

/**
 * Walks the pages of the running application whose #[IsGranted] names a right
 * that knows areas and whose address holds a record, and asks each of them for
 * a record of another area than the account's own (SEC-08).
 *
 * A record is known by the part of the address before its parameter, e.g.
 * "bookings/{id}"; for each kind the caller gives builders of its variants (a
 * regular booking, a transfer), each creating a new record of the other area
 * and returning the value for the address. A builder gets the
 * values built so far for the same address, so a receipt can belong to the
 * booking before it. A page with a record the walk does not know is reported.
 * A request other than GET carries the fields and the token of the form that
 * sends to it on a page of the same records, as the administrator sees it;
 * a request for which no page has such a form is reported.
 *
 *     $walk = new AreaWalk($client, $account, ['bookings/{id}' => [fn(array $built): string => ...]]);
 *     self::assertSame([], $walk->findings());
 */
final class AreaWalk
{
    public const string UNKNOWN_RECORD = 'a record the walk does not know';
    public const string ANSWERED = 'answers a record of another area with';
    public const string NO_FORM = 'no page of its record has a form that sends to it with a valid token';

    /** @var list<string> route names the walk sent requests to */
    private array $walked = [];

    /**
     * @param array<string, non-empty-list<callable(array<string, string>): string>> $records kind ("<segment>/{<parameter>}") => builders of its variants
     */
    public function __construct(
        private readonly KernelBrowser $client,
        private readonly TestPrincipal $account,
        private readonly array $records,
    ) {
    }

    /**
     * @param string|null $routePrefix only routes whose name starts with it
     *
     * @return list<string> findings "<route>: UNKNOWN_RECORD <kind>", "<route> <method>: NO_FORM" or "<route> <method>: ANSWERED <status>"
     */
    public function findings(?string $routePrefix = null): array
    {
        $router = $this->client->getContainer()->get('router');
        if (!$router instanceof RouterInterface) {
            throw new LogicException('The application has no router.');
        }

        $findings = [];
        foreach ($router->getRouteCollection()->all() as $name => $route) {
            if ($routePrefix !== null && !str_starts_with($name, $routePrefix)) {
                continue;
            }
            $kinds = $this->recordKinds($route);
            if ($kinds === []) {
                continue;
            }
            $methods = array_values(array_diff($route->getMethods() ?: ['GET', 'POST'], ['HEAD', 'OPTIONS'])) ?: ['GET'];
            $methods = array_values(array_filter($methods, fn(string $method): bool => $this->areaScopedRights($route, $method) !== []));
            if ($methods === []) {
                continue;
            }
            $unknown = array_diff_key($kinds, $this->records);
            if ($unknown !== []) {
                foreach (array_keys($unknown) as $kind) {
                    $findings[] = sprintf('%s: %s %s', $name, self::UNKNOWN_RECORD, $kind);
                }
                continue;
            }

            foreach ($methods as $method) {
                // Records of their own for every request: a page that leaks may also change or remove what it reached.
                // A request other than GET takes the first variant of the records whose page has its form.
                $variants = max(array_map(fn(string $kind): int => count($this->records[$kind]), array_keys($kinds)));
                $values = null;
                for ($variant = 0; $variant < ($method === 'GET' ? 1 : $variants); ++$variant) {
                    $built = [];
                    $parameters = [];
                    foreach ($kinds as $kind => $variable) {
                        $builders = $this->records[$kind];
                        $built[$kind] = ($builders[min($variant, count($builders) - 1)])($built);
                        $parameters[$variable] = $built[$kind];
                    }
                    $path = $router->generate($name, $parameters);
                    $this->client->getCookieJar()->clear();
                    $this->client->loginUser($this->administrator(), AdminFixture::FIREWALL);
                    $values = $method === 'GET' ? [] : $this->formValues($router, $path, $built);
                    if ($values !== null) {
                        break;
                    }
                }
                if ($values === null) {
                    $findings[] = sprintf('%s %s: %s', $name, $method, self::NO_FORM);
                    continue;
                }
                $status = $this->send($method, $path, $values);
                $this->walked[] = $name;
                if ($status !== 403 && $status !== 404) {
                    $findings[] = sprintf('%s %s: %s %d', $name, $method, self::ANSWERED, $status);
                }
            }
        }

        return array_values(array_unique($findings));
    }

    /** @return list<string> the routes the last walks sent requests to */
    public function walked(): array
    {
        return array_values(array_unique($this->walked));
    }

    /**
     * Sent as the account in the session the administrator's page ran in, so the token of its form is valid;
     * the origin makes a stateless token valid as well.
     *
     * @param array<array-key, mixed> $values
     */
    private function send(string $method, string $path, array $values): int
    {
        $this->account->during($this->client, fn() => $this->client->request($method, $path, $values, [], ['HTTP_ORIGIN' => 'http://localhost']));

        return $this->client->getResponse()->getStatusCode();
    }

    /**
     * The fields, token included, of the form that sends to $path, from a page of the same records as the
     * administrator sees it: every GET route whose records are among $built; null when none has that form.
     *
     * @param array<string, string> $built
     *
     * @return array<array-key, mixed>|null
     */
    private function formValues(RouterInterface $router, string $path, array $built): ?array
    {
        foreach ($router->getRouteCollection()->all() as $route) {
            $methods = $route->getMethods();
            if ($methods !== [] && !in_array('GET', $methods, true)) {
                continue;
            }
            $kinds = $this->recordKinds($route);
            if ($kinds === [] || array_diff_key($kinds, $built) !== []) {
                continue;
            }
            $parameters = [];
            foreach ($kinds as $kind => $variable) {
                $parameters[$variable] = $built[$kind];
            }
            $pagePath = $this->generate($router, $route, $parameters);
            $page = $this->client->request('GET', $pagePath);
            if ($this->client->getResponse()->getStatusCode() !== 200) {
                continue;
            }
            // A form without an action sends to its own page; a button may send its form elsewhere.
            $senders = $page->filter('form, button[formaction], input[formaction]')->reduce(static function (Crawler $sender) use ($path, $pagePath): bool {
                $action = (string) $sender->attr($sender->nodeName() === 'form' ? 'action' : 'formaction');

                return ($action === '' ? $pagePath : parse_url($action, PHP_URL_PATH)) === $path;
            });
            $node = $senders->getNode(0);
            if ($node instanceof DOMElement) {
                return (new Form($node, 'http://localhost' . $pagePath))->getPhpValues();
            }
        }

        return null;
    }

    /** @param array<string, string> $parameters */
    private function generate(RouterInterface $router, Route $route, array $parameters): string
    {
        foreach ($router->getRouteCollection()->all() as $name => $candidate) {
            if ($candidate === $route) {
                return $router->generate($name, $parameters);
            }
        }
        throw new LogicException('The route is not in the router.');
    }

    /**
     * The records in the address: kind ("<segment before it>/{<parameter>}") => parameter, in the order of the path.
     *
     * @return array<string, string>
     */
    private function recordKinds(Route $route): array
    {
        $kinds = [];
        $segments = explode('/', trim($route->getPath(), '/'));
        foreach ($segments as $index => $segment) {
            if (preg_match('/^\{!?(\w+)(?:<[^>]*>)?(?:\?[^}]*)?\}$/', $segment, $match) !== 1 || $route->hasDefault($match[1])) {
                continue;
            }
            $kinds[($index > 0 ? $segments[$index - 1] : '') . '/{' . $match[1] . '}'] = $match[1];
        }

        return $kinds;
    }

    /** @return list<string> the rights that know areas the #[IsGranted] of the controller names for this method */
    private function areaScopedRights(Route $route, string $method): array
    {
        $rights = $this->client->getContainer()->get(RightRegistry::class);
        if (!$rights instanceof RightRegistry) {
            throw new LogicException('The application has no registry of rights.');
        }
        $named = [];
        foreach ($this->grantedAttributes($route) as $granted) {
            $only = array_map('strtoupper', (array) $granted->methods);
            if ($only !== [] && !in_array($method, $only, true)) {
                continue;
            }
            if (is_string($granted->attribute) && $rights->get($granted->attribute)?->areaScoped === true) {
                $named[] = $granted->attribute;
            }
        }

        return $named;
    }

    /** @return list<IsGranted> on the class of the controller and on its method */
    private function grantedAttributes(Route $route): array
    {
        $controller = $route->getDefault('_controller');
        if (is_array($controller) && count($controller) === 2) {
            $controller = implode('::', $controller);
        }
        if (!is_string($controller)) {
            return [];
        }
        [$class, $method] = str_contains($controller, '::') ? explode('::', $controller, 2) : [$controller, '__invoke'];
        if (!class_exists($class) || !method_exists($class, $method)) {
            return [];
        }
        $attributes = [
            ...(new ReflectionClass($class))->getAttributes(IsGranted::class),
            ...(new ReflectionMethod($class, $method))->getAttributes(IsGranted::class),
        ];

        return array_map(static fn($attribute): IsGranted => $attribute->newInstance(), $attributes);
    }

    private function administrator(): Admin
    {
        $entityManager = $this->client->getContainer()->get(EntityManagerInterface::class);
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new LogicException('The application has no entity manager.');
        }

        return $entityManager->getRepository(Admin::class)->findOneBy([]) ?? AdminFixture::create($this->client);
    }
}
