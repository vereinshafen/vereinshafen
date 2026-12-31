<?php

namespace Vereinshafen\Fixture;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class FixtureModule extends AbstractBundle
{
    /**
     * @param array<mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->services()
            ->defaults()->autowire()->autoconfigure()
            ->load('Vereinshafen\\Fixture\\', __DIR__ . '/')
            ->exclude(__DIR__ . '/FixtureModule.php');
    }
}
