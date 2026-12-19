<?php

// Only PHP sources of the application are formatted. The planning documents
// in .project/ and CLAUDE.md are read by their line structure and must not
// be touched by any formatter.
$finder = (new PhpCsFixer\Finder())
    ->in(__DIR__)
    ->exclude(['var', 'docs', 'e2e', 'node_modules'])
    ->notPath([
        'config/bundles.php',
        'config/reference.php',
    ])
;

return (new PhpCsFixer\Config())
    ->setRules([
        '@Symfony' => true,
        // Test names carry requirement IDs (OPS_03_...) so a filter can select them.
        'php_unit_method_casing' => false,
    ])
    ->setFinder($finder)
;
