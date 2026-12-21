<?php

/*
 * bin/module-takeover of the test environment: the same program with the test
 * kernel, so it finds the test modules.
 */

use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Module\ModuleTakeOver;
use Vereinshafen\Core\Module\ModuleTakeOverMain;
use Vereinshafen\Core\Tests\Support\TestKernel;

$projectDir = dirname(__DIR__, 2);
require $projectDir . '/vendor/autoload.php';

$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';

/** @var list<string> $arguments */
$arguments = array_slice($_SERVER['argv'], 1);
exit(ModuleTakeOverMain::run($projectDir, __FILE__, $arguments, static function (array $config) use ($projectDir): ModuleTakeOver {
    $dataDir = (string) ($config['VEREINSHAFEN_DATA_DIR'] ?? '');

    return new ModuleTakeOver(
        $projectDir,
        $config,
        static fn(?ModuleState $state, bool $bare): TestKernel => new TestKernel('test', ($_SERVER['APP_DEBUG'] ?? '0') === '1', $state, $bare),
        $dataDir . '/delivered'
    );
}));
