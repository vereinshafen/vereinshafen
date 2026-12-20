<?php

declare(strict_types=1);

use Vereinshafen\Core\Module\InstalledModule;
use Vereinshafen\Core\Module\ModuleAutoloader;

require_once __DIR__ . '/vendor/autoload.php';

// Modules checked out in modules/ (and the test modules of the end-to-end tests) are not in the
// Composer autoloader; PHPStan needs their classes as the application loads them.
foreach (glob(__DIR__ . '/{modules,e2e/fixtures/modules}/*/composer.json', GLOB_BRACE) ?: [] as $file) {
    ModuleAutoloader::register(InstalledModule::fromFolder(dirname($file)));
}
