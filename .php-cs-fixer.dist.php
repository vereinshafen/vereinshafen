<?php

$finder = (new PhpCsFixer\Finder())
    ->in(__DIR__)
    ->exclude(['.claude', '.project', 'config', 'modules', 'var']);

return (new PhpCsFixer\Config())
    ->setRules([
        '@Symfony' => true,
        // Test names carry the requirement ID (testMOD_13_Update), so a filter selects them.
        'php_unit_method_casing' => false,
    ])
    ->setFinder($finder);
