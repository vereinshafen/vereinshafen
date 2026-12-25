<?php

/**
 * Writes the release archive of the built application in /app.
 *
 * Usage: php docker/release-archive.php <app dir> <output dir>
 */

use Vereinshafen\Core\Version;

[, $app, $out] = ($_SERVER['argv'] ?? []) + [null, '/app', '/release'];

require $app . '/vendor/autoload.php';

const TOP = 'vereinshafen/';

/** Paths (relative to the application folder) that never go into the archive. */
const EXCLUDED = [
    '#^\.#',
    '#^(Dockerfile|docker|compose[^/]*\.yaml|CLAUDE\.md|phpunit\.dist\.xml|phpstan[^/]*|bin/(phpunit|third-party)|symfony\.lock|licenses/libraries\.php)(/|$)#',
    '#^config/(reference\.php|services_(test|dev)\.yaml|packages/(test|dev|web_profiler\.[^/]+)|routes/(dev|web_profiler\.php))(/|$)#',
    '#^var/#',
    '#^(tests|docs|e2e|samples|node_modules)(/|$)#',
];

$zip = new ZipArchive();
$file = sprintf('%s/vereinshafen-%s.zip', $out, Version::CURRENT);
if (!is_dir($out)) {
    mkdir($out, 0o755, true);
}
if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "Cannot write $file\n");
    exit(1);
}

$hosting = $app . '/docker/hosting';
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($app, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST,
);
foreach ($iterator as $path => $info) {
    $relative = substr($path, strlen($app) + 1);
    $excluded = false;
    foreach (EXCLUDED as $pattern) {
        if (preg_match($pattern, $relative)) {
            $excluded = true;
            break;
        }
    }
    if ($excluded) {
        continue;
    }
    if ($info->isDir()) {
        $zip->addEmptyDir(TOP . $relative);
    } else {
        $zip->addFile($path, TOP . $relative);
        $zip->setExternalAttributesName(TOP . $relative, ZipArchive::OPSYS_UNIX, ($info->getPerms() & 0o777) << 16);
    }
}

$zip->addFile($hosting . '/root.htaccess', TOP . '.htaccess');
$zip->addFile($hosting . '/public.htaccess', TOP . 'public/.htaccess');
foreach (['var', 'var/data', 'vendor', 'config', 'src', 'core-modules'] as $dir) {
    $zip->addFile($hosting . '/deny.htaccess', TOP . $dir . '/.htaccess');
}
$zip->addEmptyDir(TOP . 'var/data');

if (!$zip->close()) {
    fwrite(STDERR, "Cannot close $file\n");
    exit(1);
}
echo $file, "\n";
