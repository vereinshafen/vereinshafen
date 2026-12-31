<?php

// Runs app:cron as bin/console does, on the modules folder given as
// the first argument. Started as a separate process by CronCommandTest.

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Vereinshafen\Kernel;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$application = new Application(new Kernel('test', true, $_SERVER['argv'][1]));
exit($application->run(new ArrayInput(['command' => 'app:cron'])));
