<?php

use Symfony\Bundle\WebProfilerBundle\WebProfilerBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

// Only where the bundle is installed (see config/bundles.php).
return static function (ContainerConfigurator $container): void {
    if ($container->env() === 'dev' && class_exists(WebProfilerBundle::class)) {
        $container->extension('web_profiler', ['toolbar' => true]);
    }
};
