<?php

// Handles one request to / on the modules folder given as the first argument
// and prints its status code. Started as separate processes by
// PendingMigrationRunnerTest::testMOD_13_SeveralRequests.

use Symfony\Component\HttpFoundation\Request;
use Vereinshafen\Kernel;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$kernel = new Kernel('test', true, $_SERVER['argv'][1]);
$request = Request::create('/');
$response = $kernel->handle($request, catch: false);
$kernel->terminate($request, $response);

echo $response->getStatusCode();
