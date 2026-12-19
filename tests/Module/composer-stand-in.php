#!/usr/bin/env php
<?php

/*
 * Stands in for Composer in the tests of the module installer: "repo add",
 * "repo remove" and "require" in the current folder, with the messages and
 * exit codes of the real one. ModuleInstallerTest copies it into the data
 * directory of a test; beside it lie
 * - composer-results.json: {"packagist": [names], "failures": {name: [exit code, message]}}
 * - composer-required.json: what "require" was asked for, written here
 * - installed.json: the packages that are there (FolderModuleSource), written here
 */

/** @return array<mixed> */
$read = static fn(string $file): array => is_file($file) ? json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR) : [];
$write = static fn(string $file, array $data): int|false => file_put_contents($file, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
$fail = static function (int $code, string $message): never {
    fwrite(STDERR, $message . "\n");
    exit($code);
};

$words = array_values(array_filter(array_slice($_SERVER['argv'], 1), static fn(string $word): bool => !str_starts_with($word, '-')));
if (!is_file('composer.json')) {
    $fail(1, 'Composer could not find a composer.json file in ' . getcwd());
}
$project = $read('composer.json');
$repositories = array_column($project['repositories'] ?? [], null, 'name');

if (in_array($words[0] ?? '', ['repo', 'repository'], true)) {
    $name = $words[2] ?? '';
    unset($repositories[$name]);
    if ($words[1] === 'add') {
        $repositories[$name] = ['name' => $name]
            + (isset($words[4]) ? ['type' => $words[3], 'url' => $words[4]] : json_decode($words[3], true, flags: JSON_THROW_ON_ERROR));
    }
    $project['repositories'] = array_values($repositories);
    if ($repositories === []) {
        unset($project['repositories']);
    }
    $write('composer.json', $project);
    exit(0);
}
if (($words[0] ?? '') !== 'require' || count($words) !== 2) {
    $fail(1, 'The stand-in does not know: ' . implode(' ', $words));
}

$write(__DIR__ . '/composer-required.json', [...$read(__DIR__ . '/composer-required.json'), $words[1]]);
[$package, $constraint] = explode(':', $words[1], 2) + [1 => null];
$results = $read(__DIR__ . '/composer-results.json');
if (isset($results['failures'][$package])) {
    $fail(...$results['failures'][$package]);
}

$folder = null;
foreach ($repositories as $repository) {
    if (($read($repository['url'] . '/composer.json')['name'] ?? null) === $package) {
        $folder = $repository['url'];
    }
}
if ($folder === null && !in_array($package, $results['packagist'], true)) {
    $fail($constraint === null ? 1 : 2, sprintf('Could not find a matching version of package %s.', $package));
}
if ($folder !== null) {
    if ($constraint === null) {
        $fail(1, sprintf('Could not find a version of package %s matching your minimum-stability (stable).', $package));
    }
    $write(__DIR__ . '/installed.json', array_values(array_unique([...$read(__DIR__ . '/installed.json'), $folder])));
}
$project['require'][$package] = $constraint ?? '^1.4';
$write('composer.json', $project);
