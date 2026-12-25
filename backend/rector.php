<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;

// CI runs it as a check (composer rector, a dry run); composer rector:fix applies the changes.
return RectorConfig::configure()
    ->withPaths([__DIR__ . '/commands', __DIR__ . '/config', __DIR__ . '/controllers', __DIR__ . '/core', __DIR__ . '/domain', __DIR__ . '/mail', __DIR__ . '/migrations', __DIR__ . '/modules', __DIR__ . '/tests', __DIR__ . '/tools', __DIR__ . '/web', __DIR__ . '/GlobalFunctions.php'])
    ->withSkip([
        __DIR__ . '/runtime',
        __DIR__ . '/web/assets',
        __DIR__ . '/tests/_output',
        __DIR__ . '/tests/Support/_generated',
    ])
    ->withCache(__DIR__ . '/runtime/rector')
    // The PHP version from composer.json's "require": "php".
    ->withPhpSets()
    ->withPreparedSets(deadCode: true, codeQuality: true, typeDeclarations: true);
