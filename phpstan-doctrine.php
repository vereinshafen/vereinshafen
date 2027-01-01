<?php

// Shows PHPStan the entities, so that it knows which ids the database fills in.

use Vereinshafen\Kernel;

require_once __DIR__ . '/vendor/autoload.php';

$kernel = new Kernel('dev', true);
$kernel->boot();

return $kernel->getContainer()->get('doctrine')->getManager();
