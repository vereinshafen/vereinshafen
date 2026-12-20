<?php

/*
 * bin/module-process of the test environment: the same program with the test
 * kernel, so it finds the test modules.
 */

use Symfony\Component\Dotenv\Dotenv;
use Vereinshafen\Core\Module\ModuleProcessMain;
use Vereinshafen\Core\Module\ModuleState;
use Vereinshafen\Core\Tests\Support\TestKernel;

$projectDir = dirname(__DIR__, 2);
require $projectDir . '/vendor/autoload.php';

$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
(new Dotenv())->bootEnv($projectDir . '/.env');

/** @param list<string>|null $onlyCore */
$kernel = static fn(ModuleState $state, bool $withoutModules, ?array $onlyCore): TestKernel => new TestKernel('test', (bool) $_SERVER['APP_DEBUG'], $state, $withoutModules, $onlyCore);

/** @var list<string> $arguments */
$arguments = array_slice($_SERVER['argv'], 1);
exit(ModuleProcessMain::run($arguments, (string) stream_get_contents(STDIN), $kernel));
