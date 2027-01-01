<?php

$finder = (new PhpCsFixer\Finder())
    ->in(__DIR__)
    ->exclude(['.claude', '.project', 'modules', 'var'])
    ->append([__DIR__ . '/bin/console'])
    ->notPath(['config/bundles.php', 'config/reference.php', 'importmap.php']);

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setRules([
        '@Symfony' => true,
        // Test names carry the requirement ID (testMOD_13_Update), so a filter selects them.
        'php_unit_method_casing' => false,
        'concat_space' => ['spacing' => 'one'],
        'yoda_style' => ['equal' => false, 'identical' => false, 'less_and_greater' => false],
        'global_namespace_import' => ['import_classes' => true, 'import_functions' => false, 'import_constants' => false],
        'native_function_invocation' => ['include' => []],
        'native_constant_invocation' => ['fix_built_in' => false, 'include' => []],
        'method_argument_space' => ['on_multiline' => 'ensure_fully_multiline'],
        'trailing_comma_in_multiline' => false
    ])
    ->setFinder($finder);
