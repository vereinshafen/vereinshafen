<?php

namespace Vereinshafen\Core\Tests\Support;

use LogicException;
use ReflectionMethod;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\UX\StimulusBundle\AssetMapper\ControllersMapGenerator;
use Twig\Environment;
use Vereinshafen\Core\Kernel;

/**
 * What the running application collects from modules (DOC-03), taken from the application itself, never from a list.
 * The tagged interfaces come from a fresh ContainerBuilder of the kernel, the places per module from the booted
 * kernel of the test environment. Reached by the tests of a module in a repository of its own, whose CI copies the
 * module into modules/ of a checkout.
 */
final class ExtensionPointCensus
{
    /** The manifest methods that deliver something, asked per module. */
    public const array MANIFEST_METHODS = ['rights', 'mailTemplates'];

    private ?ContainerBuilder $builder = null;

    public function __construct(private readonly Kernel $kernel)
    {
    }

    /**
     * Interfaces of the autoconfiguration whose name starts with "Vereinshafen\", with the tags they give.
     *
     * @return array<class-string, list<string>> interface => tag names
     */
    public function taggedInterfaces(): array
    {
        $tagged = [];
        foreach ($this->builder()->getAutoconfiguredInstanceof() as $type => $definition) {
            if (str_starts_with($type, 'Vereinshafen\\') && interface_exists($type)) {
                $tagged[$type] = array_keys($definition->getTags());
            }
        }
        ksort($tagged);

        return $tagged;
    }

    /** What the running application reads or records for the module $id. */
    public function modulePlaces(string $id): ModulePlaces
    {
        $this->kernel->boot();
        $container = $this->kernel->getContainer()->get('test.service_container');
        if (!$container instanceof ContainerInterface) {
            throw new LogicException('The census needs the kernel of the test environment.');
        }

        return new ModulePlaces($this->publicRoutes($container, $id), $this->sources($id), $this->styles($container, $id), $this->controllers($container, $id));
    }

    /** @return list<string> */
    private function publicRoutes(ContainerInterface $container, string $id): array
    {
        $router = $container->get('router');
        if (!$router instanceof RouterInterface) {
            throw new LogicException('The application has no router.');
        }
        $ids = array_map(strval(...), array_keys($this->kernel->registeredModules()->modules));
        // A route belongs to the longest id its name starts with: mass_mail_x is not the module mass's.
        usort($ids, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));

        $routes = [];
        foreach ($router->getRouteCollection()->all() as $name => $route) {
            if ($route->getOption('public') !== true) {
                continue;
            }
            foreach ($ids as $owner) {
                if (str_starts_with($name, $owner . '_')) {
                    if ($owner === $id) {
                        $routes[] = $name;
                    }
                    break;
                }
            }
        }
        sort($routes);

        return $routes;
    }

    /** @return array<string, list<string>> */
    private function sources(string $id): array
    {
        $state = $this->kernel->registeredModules();
        $entry = $state->modules[$id] ?? null;
        if ($entry === null) {
            return [];
        }
        $package = $this->kernel->moduleSource()->packages($state)[$entry->package] ?? null;

        return $package === null ? [] : $package->sources();
    }

    /** @return list<string> */
    private function styles(ContainerInterface $container, string $id): array
    {
        $twig = $container->get('twig');
        if (!$twig instanceof Environment) {
            throw new LogicException('The application has no Twig.');
        }
        $function = $twig->getFunction('module_styles');
        if ($function === null || !is_callable($function->getCallable())) {
            throw new LogicException('The application offers no module_styles().');
        }
        $urls = ($function->getCallable())();
        if (!is_array($urls)) {
            throw new LogicException('module_styles() returns no list.');
        }

        return array_values(array_filter(
            array_map(strval(...), $urls),
            static fn(string $url): bool => str_starts_with($url, '/assets/' . $id . '/')
        ));
    }

    /** @return list<string> */
    private function controllers(ContainerInterface $container, string $id): array
    {
        $generator = $container->get('stimulus.asset_mapper.controllers_map_generator');
        if (!$generator instanceof ControllersMapGenerator) {
            throw new LogicException('The application has no map of script controllers.');
        }

        $controllers = [];
        foreach ($generator->getControllersMap() as $name => $controller) {
            if (str_starts_with($controller->asset->logicalPath, $id . '/')) {
                $controllers[] = (string) $name;
            }
        }
        sort($controllers);

        return $controllers;
    }

    /** A fresh build of the container with nothing removed; built once per census. */
    private function builder(): ContainerBuilder
    {
        if ($this->builder === null) {
            (new ReflectionMethod($this->kernel, 'initializeBundles'))->invoke($this->kernel);
            $builder = (new ReflectionMethod($this->kernel, 'buildContainer'))->invoke($this->kernel);
            if (!$builder instanceof ContainerBuilder) {
                throw new LogicException('The kernel built no container.');
            }
            $builder->getCompilerPassConfig()->setRemovingPasses([]);
            $builder->compile();
            $this->builder = $builder;
        }

        return $this->builder;
    }
}
