<?php

declare(strict_types=1);

// What the entry points set up before the app runs, so PHPStan knows Yii. It never runs the
// configuration, so it reads no environment variables. yii2-extensions/phpstan types Yii::$app
// from tools/phpstan/config.php.

if (!defined('YII_DEBUG')) {
    define('YII_DEBUG', true);
}
if (!defined('YII_ENV')) {
    define('YII_ENV', 'test');
}

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../vendor/yiisoft/yii2/Yii.php';
