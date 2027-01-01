<?php

declare(strict_types=1);

use ComposerUnused\ComposerUnused\Configuration\Configuration;
use ComposerUnused\ComposerUnused\Configuration\NamedFilter;

// composer-unused (composer deps): every package in "require" is used by the app's code.
return static function (Configuration $config): Configuration {
    /** @var array{name: string} $composer */
    $composer = json_decode((string) file_get_contents(__DIR__ . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);

    // Besides the autoloaded folders: the configuration and the entry points, which load
    // phpdotenv and configure the mailer.
    $config->setAdditionalFilesFor($composer['name'], [
        ...glob(__DIR__ . '/config/*.php') ?: [],
        __DIR__ . '/public/index.php',
        __DIR__ . '/bin/yii',
    ]);

    // Extensions the code reaches through Yii, never by calling their functions:
    // intl through Yii's formatter and validators, pdo_pgsql through the DSN.
    $config->addNamedFilter(NamedFilter::fromString('ext-intl'));
    $config->addNamedFilter(NamedFilter::fromString('ext-pdo_pgsql'));

    return $config;
};
