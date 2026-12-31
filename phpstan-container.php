<?php

// Tells PHPStan where the dev container lies: its folder carries a hash (Kernel::getCacheDir()).

use Vereinshafen\Kernel;

require_once __DIR__ . '/vendor/autoload.php';

$kernel = new Kernel('dev', true, __DIR__ . '/modules');

return [
    'parameters' => [
        'symfony' => [
            'containerXmlPath' => $kernel->getBuildDir() . '/Vereinshafen_KernelDevDebugContainer.xml'
        ]
    ]
];
