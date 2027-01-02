<?php

use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Vereinshafen\Kernel;

require dirname(__DIR__) . '/vendor/autoload.php';

// The test database may start empty while cache folders remain: their marker
// "migrations-done" would then skip the migrations.
$filesystem = new Filesystem();
$filesystem->remove(dirname(__DIR__) . '/var/cache/test');

// Each test runs in a transaction that is rolled back (dama/doctrine-test-bundle), and the session handler has a
// connection of its own: the first request runs the migrations of the core here, before the first test, for good.
$modules = sys_get_temp_dir() . '/vereinshafen-modules-bootstrap';
$filesystem->remove($modules);
$filesystem->mkdir($modules);
$kernel = new Kernel('test', true, $modules);
$request = Request::create('/login');
$kernel->terminate($request, $kernel->handle($request));
$kernel->shutdown();
