<?php

use Symfony\Component\Filesystem\Filesystem;

require dirname(__DIR__) . '/vendor/autoload.php';

// The test database may start empty while cache folders remain: their marker
// "migrations-done" would then skip the migrations.
(new Filesystem())->remove(dirname(__DIR__) . '/var/cache/test');
