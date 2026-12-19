<?php

namespace Vereinshafen\Core\Module;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The routes of a module come from its config/routes.yaml under its URL prefix.
 * The tag routing.controller would import its controllers a second time, without the prefix.
 */
final readonly class ModuleRoutingPass implements CompilerPassInterface
{
    /** @param list<string> $namespaces namespaces of the module bundles, without a trailing backslash */
    public function __construct(private array $namespaces)
    {
    }

    public function process(ContainerBuilder $container): void
    {
        foreach ($container->getDefinitions() as $id => $definition) {
            $class = $definition->getClass() ?? $id;
            foreach ($this->namespaces as $namespace) {
                if (str_starts_with($class, $namespace . '\\')) {
                    $definition->clearTag('routing.controller');
                }
            }
        }
    }
}
