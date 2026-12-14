<?php

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;
use PhpCsFixer\Runner\Parallel\ParallelConfigFactory;

$finder = new Finder()
    ->in([__DIR__ . '/api', __DIR__ . '/common', __DIR__ . '/console', __DIR__ . '/tests'])
    ->exclude(['runtime', 'web/assets', '_output', 'Support/_generated'])
    ->append([__FILE__, __DIR__ . '/yii', __DIR__ . '/rector.php', __DIR__ . '/phpstan-bootstrap.php']);

return new Config()
    ->setParallelConfig(ParallelConfigFactory::detect())
    ->setRiskyAllowed(true)
    ->setRules([
        '@PER-CS' => true,
        '@PHP8x4Migration' => true,
        'declare_strict_types' => true,
        'strict_param' => true,
        'strict_comparison' => true,
        'native_function_invocation' => ['include' => ['@compiler_optimized'], 'scope' => 'namespaced'],
        'no_unused_imports' => true,
        'ordered_imports' => ['imports_order' => ['class', 'function', 'const'], 'sort_algorithm' => 'alpha'],
        'global_namespace_import' => ['import_classes' => true, 'import_functions' => false, 'import_constants' => false],
        'single_quote' => true,
        'no_superfluous_phpdoc_tags' => ['allow_mixed' => true],
        'phpdoc_trim' => true,
        'void_return' => true,
    ])
    ->setCacheFile(__DIR__ . '/runtime/.php-cs-fixer.cache')
    ->setFinder($finder);
