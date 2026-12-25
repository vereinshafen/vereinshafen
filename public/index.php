<?php

// First, in syntax every PHP 7 accepts: the rest of the product needs PHP 8.4, and the autoloader's own
// platform check would stop with an English message. Same text as "requirements" in translations/core.de.yaml.
// @phpstan-ignore if.alwaysFalse (the product needs PHP 8.4, so for the analysis the check is always false, and it must stay for older servers)
if (version_compare(PHP_VERSION, '8.4', '<')) {
    http_response_code(200);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><title>Voraussetzungen fehlen</title></head><body>'
        . '<h1>Voraussetzungen fehlen</h1><p>Der Server erfüllt nicht alle Voraussetzungen. Behebe Folgendes und lade die Seite neu.</p>'
        . '<ul><li>PHP 8.4 oder neuer ist nötig, hier läuft PHP ' . htmlspecialchars(PHP_VERSION, ENT_QUOTES) . '.</li></ul></body></html>';
    exit;
}

use Vereinshafen\Core\Install\Emergency;
use Vereinshafen\Core\Install\FrontDoor;
use Vereinshafen\Core\Install\FrontDoorRoute;
use Vereinshafen\Core\Kernel;
use Vereinshafen\Core\Module\EmergencyModules;

$projectDir = dirname(__DIR__);

// Before the Symfony runtime, which stops when neither .env nor .env.local.php exists, and before the autoloader:
// the runtime returns at once when the autoloader is already loaded. The door needs these files only.
foreach (['Environment/Setting', 'Environment/DataDirectory', 'Install/Emergency', 'Install/FrontDoorRoute', 'Install/InstalledVersion', 'Version', 'Install/FrontDoor'] as $file) {
    require_once $projectDir . '/src/' . $file . '.php';
}

// @phpstan-ignore vereinshafen.environmentRead (a request variable of the web server, no setting)
$requestUri = $_SERVER['REQUEST_URI'] ?? null;
$requestUri = is_string($requestUri) ? $requestUri : null;
// @phpstan-ignore vereinshafen.environmentRead (a request variable of the web server, no setting)
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? null;
$requestMethod = is_string($requestMethod) ? $requestMethod : 'GET';
$path = parse_url($requestUri ?? '/', PHP_URL_PATH);
$path = is_string($path) ? $path : '/';
$route = FrontDoor::route($projectDir, $_SERVER + $_ENV, $path, $requestMethod);
if ($route === FrontDoorRoute::TakeOver) {
    // One step of the take-over; the runtime brings the environment of the application.
    require_once $projectDir . '/vendor/autoload_runtime.php';
    $redirect = FrontDoor::takeOverStep($projectDir, $_SERVER + $_ENV, $requestUri ?? $path);
    if ($redirect !== null) {
        $redirect->send();
        exit;
    }
    $route = FrontDoorRoute::Application;
}
if ($route === FrontDoorRoute::Application) {
    require_once $projectDir . '/vendor/autoload_runtime.php';

    $dataDir = FrontDoor::dataDir($projectDir, $_SERVER + $_ENV);
    if (Emergency::safeMode($dataDir)) {
        $_SERVER['VEREINSHAFEN_SAFE_MODE'] = $_ENV['VEREINSHAFEN_SAFE_MODE'] = '1';
    }
    EmergencyModules::apply($projectDir, $dataDir);

    return static function (array $context) {
        return new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']);
    };
}

require_once $projectDir . '/vendor/autoload.php';
if ($route === FrontDoorRoute::Maintenance) {
    FrontDoor::maintenancePage($projectDir)->send();
} elseif ($route === FrontDoorRoute::Installer) {
    (new Vereinshafen\Core\Install\WebInstaller($projectDir))->handle($requestMethod, $_SERVER, $_POST)->send();
} elseif ($route === FrontDoorRoute::Update) {
    $method = $requestMethod;
    (new Vereinshafen\Core\Install\UpdatePage($projectDir, FrontDoor::localConfig($projectDir)))->handle($method, $path, $_SERVER, $_POST, $_COOKIE)->send();
} elseif ($route === FrontDoorRoute::ModuleRun) {
    Vereinshafen\Core\Module\ModuleRunRequest::handle($projectDir, FrontDoor::localConfig($projectDir), basename($path))->send();
} else {
    (new Vereinshafen\Core\Install\SchemaRun($projectDir, FrontDoor::localConfig($projectDir)))->handle()->send();
}
