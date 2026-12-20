<?php

// The cache directory has the hash of the module set in its name; the newest container is the one in use.
$files = glob(dirname(__DIR__) . '/var/cache/prod-*/*.preload.php') ?: [];
usort($files, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));
if ($files !== []) {
    require $files[0];
}
