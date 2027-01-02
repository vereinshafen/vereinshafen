<?php

// Written by hand in place of Composer's: a new loader on every include, so two copies of this folder in one
// PHP process do not declare Composer's classes twice.

use Composer\Autoload\ClassLoader;

$loader = new ClassLoader();
$loader->addPsr4('Acme\\Greeting\\', __DIR__ . '/acme/greeting/src/');
// A copy of a class the core has as well (tests/Module/CoreOrPackage.php).
$loader->addPsr4('Vereinshafen\\Tests\\Module\\', __DIR__ . '/acme/greeting/core/');
$loader->register(true);

return $loader;
