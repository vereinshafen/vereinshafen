<?php

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}

// The core schema of the test database is brought up once per run.
if ('test' === ($_SERVER['APP_ENV'] ?? null)) {
    $kernel = new Vereinshafen\Core\Kernel('test', false);
    $kernel->boot();
    $runner = $kernel->getContainer()->get(Vereinshafen\Core\Schema\MigrationRunner::class);
    assert($runner instanceof Vereinshafen\Core\Schema\MigrationRunner);
    $runner->migrate('core');
    $kernel->shutdown();
}
