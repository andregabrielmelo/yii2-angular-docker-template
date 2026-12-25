<?php

declare(strict_types=1);

// Loaded once before the suites: the same setup the entry points do, as the test environment.
// YII_DEBUG stays off, so the tests see what production clients see (no exception details).

define('YII_ENV', 'test');
define('YII_DEBUG', false);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../vendor/yiisoft/yii2/Yii.php';
require_once __DIR__ . '/../config/bootstrap.php';
