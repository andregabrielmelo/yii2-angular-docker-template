<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;

// CI runs it as a check (composer rector, a dry run); composer rector:fix applies the changes.
return RectorConfig::configure()
    ->withPaths([__DIR__ . '/api', __DIR__ . '/common', __DIR__ . '/console'])
    ->withSkip([
        __DIR__ . '/api/runtime',
        __DIR__ . '/api/web/assets',
        __DIR__ . '/console/runtime',
    ])
    ->withCache(__DIR__ . '/runtime/rector')
    // The PHP version from composer.json's "require": "php".
    ->withPhpSets()
    ->withPreparedSets(deadCode: true, codeQuality: true, typeDeclarations: true);
