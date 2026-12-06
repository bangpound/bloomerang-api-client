<?php

/**
 * Same rule set as bloomerang-cli: PSR-12 for structure, plus a few rules that
 * fix something real. Deliberately NOT @Symfony: its phpdoc rules reflow and
 * can delete docblock text, and in this repository the docblocks record
 * measured API behaviour that is not derivable from the code. Anything that
 * touches comment or docblock TEXT stays off. If you add a rule, say here what
 * it fixes.
 */
$finder = (new PhpCsFixer\Finder())
    ->in([__DIR__ . '/src', __DIR__ . '/tests'])
;

return (new PhpCsFixer\Config())
    // CI runs the lowest supported PHP; locally a newer PHP is fine because
    // none of these rules emit version-specific syntax.
    ->setUnsupportedPhpVersionAllowed(true)
    ->setRiskyAllowed(false)
    ->setRules([
        '@PSR12' => true,
        'ordered_imports' => ['sort_algorithm' => 'alpha'],
        'no_unused_imports' => true,
        'array_syntax' => ['syntax' => 'short'],
        'no_trailing_whitespace' => true,
        'no_whitespace_in_blank_line' => true,
    ])
    ->setFinder($finder)
;
