<?php

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;
use PhpCsFixer\Runner\Parallel\ParallelConfigFactory;
use tools\CodeStyle\NoUnneededStringBracesFixer;

$finder = new Finder()
    ->in([__DIR__ . '/commands', __DIR__ . '/config', __DIR__ . '/controllers', __DIR__ . '/core', __DIR__ . '/domain', __DIR__ . '/mail', __DIR__ . '/migrations', __DIR__ . '/modules', __DIR__ . '/tests', __DIR__ . '/tools', __DIR__ . '/web'])
    ->exclude(['assets'])
    ->append([__FILE__, __DIR__ . '/yii', __DIR__ . '/GlobalFunctions.php', __DIR__ . '/rector.php', __DIR__ . '/phpstan-bootstrap.php', __DIR__ . '/composer-unused.php']);

return new Config()
    ->setParallelConfig(ParallelConfigFactory::detect())
    ->setRiskyAllowed(true)
    ->registerCustomFixers([new NoUnneededStringBracesFixer()])
    ->setRules([
        '@PER-CS' => true,
        '@PHP8x4Migration' => true,
        'declare_strict_types' => true,
        'strict_param' => true,
        'strict_comparison' => true,
        'no_unused_imports' => true,
        'ordered_imports' => ['imports_order' => ['class', 'function', 'const'], 'sort_algorithm' => 'alpha'],
        // Classes are imported; global functions and constants are called plainly: `is_string()`,
        // never `\is_string()` or `use function is_string;` (docs/php-conventions.md, A1). These
        // three rules do it together, over two runs: global_namespace_import turns an imported
        // `strlen()` into `\strlen()`, and native_*_invocation (strict) drops the backslash on the
        // next run. composer cs:fix runs the fixer twice for that.
        'global_namespace_import' => ['import_classes' => true, 'import_functions' => false, 'import_constants' => false],
        'native_function_invocation' => ['include' => [], 'strict' => true],
        'native_constant_invocation' => ['fix_built_in' => false, 'include' => [], 'strict' => true],
        'no_extra_blank_lines' => true,
        // Imports the fully qualified names Rector writes (\app\domain\users\models\User in code).
        'fully_qualified_strict_types' => ['import_symbols' => true],
        'single_quote' => true,
        // "role $name", not "role {$name}" (docs/php-conventions.md, A2).
        'App/no_unneeded_string_braces' => true,
        'no_superfluous_phpdoc_tags' => ['allow_mixed' => true],
        'phpdoc_trim' => true,
        'void_return' => true,
        // docs/php-conventions.md, B.
        'logical_operators' => true,
        'no_useless_else' => true,
        'no_superfluous_elseif' => true,
        'no_useless_return' => true,
        'simplified_if_return' => true,
        'combine_consecutive_issets' => true,
        'combine_consecutive_unsets' => true,
        'modernize_strpos' => true,
        'no_alias_functions' => ['sets' => ['@all']],
        'random_api_migration' => ['replacements' => ['rand' => 'random_int', 'mt_rand' => 'random_int']],
    ])
    ->setCacheFile(__DIR__ . '/runtime/.php-cs-fixer.cache')
    ->setFinder($finder);
