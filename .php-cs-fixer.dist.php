<?php

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

// Only PHP sources of the application are formatted. The planning documents
// in .project/ and CLAUDE.md are read by their line structure and must not
// be touched by any formatter.
$finder = (new Finder())
    ->in(__DIR__)
    ->exclude(['var', 'docs', 'e2e', 'node_modules'])
    ->notPath([
        'config/bundles.php',
        'config/reference.php',
    ])
;

return (new Config())
    // native_function_invocation and native_constant_invocation are risky
    // rules; here they only remove backslashes.
    ->setRiskyAllowed(true)
    ->setRules([
        '@Symfony' => true,
        // Test names carry requirement IDs (OPS_03_...) so a filter can select them.
        'php_unit_method_casing' => false,

        // Section 4
        'concat_space' => ['spacing' => 'one'],
        'function_declaration' => ['closure_fn_spacing' => 'none'],
        'method_argument_space' => [
            'after_heredoc' => true,
            'on_multiline' => 'ensure_fully_multiline',
        ],
        'yoda_style' => [
            'equal' => false,
            'identical' => false,
            'less_and_greater' => false,
        ],

        // Section 3
        'global_namespace_import' => [
            'import_classes' => true,
            'import_constants' => null,
            'import_functions' => null,
        ],
        'native_function_invocation' => [
            'include' => [],
            'strict' => true,
        ],
        'native_constant_invocation' => [
            'fix_built_in' => false,
            'include' => [],
            'strict' => true,
        ],
    ])
    ->setFinder($finder)
;
