<?php

use Symfony\Bundle\WebProfilerBundle\WebProfilerBundle;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

// Only in dev and where the bundle is installed (see config/bundles.php).
return static function (RoutingConfigurator $routes): void {
    if ($routes->env() === 'dev' && class_exists(WebProfilerBundle::class)) {
        $routes->import('@WebProfilerBundle/Resources/config/routing/wdt.php')->prefix('/_wdt')->options(['login_only' => true]);
        $routes->import('@WebProfilerBundle/Resources/config/routing/profiler.php')->prefix('/_profiler')->options(['login_only' => true]);
    }
};
