<?php

use Vereinshafen\Core\Install\FrontDoor;
use Vereinshafen\Core\Install\FrontDoorRoute;
use Vereinshafen\Core\Kernel;

$projectDir = dirname(__DIR__);

// Before the Symfony runtime, which stops when neither .env nor .env.local.php exists, and before the autoloader:
// the runtime returns at once when the autoloader is already loaded. The door needs these files only.
foreach (['Environment/DataDirectory', 'Install/FrontDoorRoute', 'Install/InstalledVersion', 'Install/FrontDoor'] as $file) {
    require_once $projectDir . '/src/' . $file . '.php';
}

$route = FrontDoor::route($projectDir, $_SERVER + $_ENV);
if ($route === FrontDoorRoute::Application) {
    require_once $projectDir . '/vendor/autoload_runtime.php';

    return static function (array $context) {
        return new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']);
    };
}

require_once $projectDir . '/vendor/autoload.php';
if ($route === FrontDoorRoute::Installer) {
    (new Vereinshafen\Core\Install\WebInstaller($projectDir))->handle(is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : 'GET', $_SERVER, $_POST)->send();
} else {
    (new Vereinshafen\Core\Install\SchemaRun($projectDir, FrontDoor::localConfig($projectDir)))->handle()->send();
}
