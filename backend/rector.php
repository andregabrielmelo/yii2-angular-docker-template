<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;

// CI runs it as a check (composer rector, a dry run); composer rector:fix applies the changes.
return RectorConfig::configure()
    ->withPaths([__DIR__ . '/config', __DIR__ . '/public', __DIR__ . '/resources', __DIR__ . '/src', __DIR__ . '/tests', __DIR__ . '/tools'])
    ->withSkip([
        __DIR__ . '/runtime',
        __DIR__ . '/public/assets',
    ])
    ->withCache(__DIR__ . '/runtime/rector')
    // The PHP version from composer.json's "require": "php".
    ->withPhpSets()
    ->withPreparedSets(deadCode: true, codeQuality: true, typeDeclarations: true);
