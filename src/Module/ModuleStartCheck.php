<?php

namespace Vereinshafen\Core\Module;

use Doctrine\Persistence\ManagerRegistry;
use ReflectionClass;
use RuntimeException;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Routing\RouterInterface;
use Throwable;
use Vereinshafen\Core\Kernel;

/**
 * The checks of a module set, in the order that finds the faults (a cache:warmup
 * must come before anything that loads Doctrine metadata). Runs in the child
 * process; builds the cache directory of the set as a side effect.
 */
final class ModuleStartCheck
{
    /** @throws RuntimeException "[step] message" */
    public function run(Kernel $kernel): void
    {
        try {
            $kernel->boot();
        } catch (Throwable $e) {
            throw new RuntimeException('[boot] ' . $e->getMessage(), 0, $e);
        }

        $application = new Application($kernel);
        $application->setAutoExit(false);
        $application->setCatchExceptions(false);

        $directories = [];
        $namespaces = [];
        foreach ($kernel->modules()->loaded() as $id => $manifest) {
            $namespaces[$id] = substr($manifest->bundle(), 0, (int) strrpos($manifest->bundle(), '\\') + 1);
            $templates = dirname((string) (new ReflectionClass($manifest->bundle()))->getFileName(), 2) . '/templates';
            if (is_dir($templates)) {
                $directories[] = $templates;
            }
        }

        $this->command($application, 'container', ['command' => 'lint:container']);
        $this->command($application, 'warmup', ['command' => 'cache:warmup']);
        $this->controllers($kernel);
        $this->command($application, 'mapping', ['command' => 'doctrine:schema:validate', '--skip-sync' => true]);
        if ($directories !== []) {
            $this->command($application, 'templates', ['command' => 'lint:twig', 'filename' => $directories]);
        }
        $this->prefixes($kernel, $namespaces);
        $this->mailTemplates($kernel);
    }

    /** @param array<string, mixed> $input */
    private function command(Application $application, string $step, array $input): void
    {
        $output = new BufferedOutput();
        try {
            $code = $application->run(new ArrayInput($input), $output);
        } catch (Throwable $e) {
            throw new RuntimeException(sprintf('[%s] %s', $step, $e->getMessage()), 0, $e);
        }
        if ($code !== 0) {
            throw new RuntimeException(sprintf('[%s] %s', $step, trim($output->fetch())));
        }
    }

    /**
     * No command finds a route to a controller that does not exist.
     */
    private function controllers(Kernel $kernel): void
    {
        $container = $kernel->getContainer();
        foreach ($this->router($kernel)->getRouteCollection() as $name => $route) {
            $controller = $route->getDefault('_controller');
            if (!is_string($controller)) {
                continue;
            }
            $parts = explode('::', $controller, 2);
            $class = $parts[0];
            $method = $parts[1] ?? '__invoke';
            if (!class_exists($class)) {
                if (!$container->has($class)) {
                    throw new RuntimeException(sprintf('[controllers] The route "%s" points to the class "%s", which does not exist.', $name, $class));
                }
                continue;
            }
            if (!method_exists($class, $method)) {
                throw new RuntimeException(sprintf('[controllers] The route "%s" points to "%s::%s", which does not exist.', $name, $class, $method));
            }
        }
    }

    private function mailTemplates(Kernel $kernel): void
    {
        foreach ($kernel->modules()->loaded() as $id => $manifest) {
            foreach ($manifest->mailTemplates() as $definition) {
                if (!str_starts_with($definition->key, $id . '.')) {
                    throw new RuntimeException(sprintf('[mail] The mail template "%s" of the module "%s" must start with "%s.".', $definition->key, $id, $id));
                }
                $texts = [];
                foreach ([$definition->subjectFile, $definition->bodyFile] as $file) {
                    $text = is_file($file) ? @file_get_contents($file) : false;
                    if ($text === false) {
                        throw new RuntimeException(sprintf('[mail] The file "%s" of the mail template "%s" cannot be read.', $file, $definition->key));
                    }
                    $texts[] = $text;
                }
                preg_match_all('/\{\{([a-z][a-z0-9_]*)\}\}/', implode("\n", $texts), $found);
                foreach (array_unique($found[1]) as $name) {
                    if (!in_array($name, $definition->placeholders, true)) {
                        throw new RuntimeException(sprintf('[mail] The mail template "%s" uses the placeholder "%s", which it does not declare.', $definition->key, $name));
                    }
                }
            }
        }
    }

    /** @param array<string, string> $namespaces */
    private function prefixes(Kernel $kernel, array $namespaces): void
    {
        foreach ($kernel->modules()->loaded() as $id => $manifest) {
            foreach ($manifest->rights() as $right) {
                if (!str_starts_with($right->key, $id . '.')) {
                    throw new RuntimeException(sprintf('[prefix] The right "%s" of the module "%s" must start with "%s.".', $right->key, $id, $id));
                }
            }
        }

        $owner = static function (string $class) use ($namespaces): ?string {
            foreach ($namespaces as $id => $namespace) {
                if (str_starts_with($class, $namespace)) {
                    return $id;
                }
            }

            return null;
        };

        $registry = $kernel->getContainer()->get('doctrine');
        if ($registry instanceof ManagerRegistry) {
            foreach ($registry->getManager()->getMetadataFactory()->getAllMetadata() as $metadata) {
                $id = $owner($metadata->getName());
                $table = method_exists($metadata, 'getTableName') ? (string) $metadata->getTableName() : '';
                if ($id !== null && !str_starts_with($table, $id . '__')) {
                    throw new RuntimeException(sprintf('[prefix] The table "%s" of the module "%s" must start with "%s__".', $table, $id, $id));
                }
            }
        }

        foreach ($this->router($kernel)->getRouteCollection() as $name => $route) {
            $controller = $route->getDefault('_controller');
            $id = is_string($controller) ? $owner(explode('::', $controller, 2)[0]) : null;
            if ($id !== null && !str_starts_with($name, $id . '_')) {
                throw new RuntimeException(sprintf('[prefix] The route "%s" of the module "%s" must start with "%s_".', $name, $id, $id));
            }
        }
    }

    private function router(Kernel $kernel): RouterInterface
    {
        $router = $kernel->getContainer()->get('router');
        if (!$router instanceof RouterInterface) {
            throw new RuntimeException('[controllers] The router is missing.');
        }

        return $router;
    }
}
