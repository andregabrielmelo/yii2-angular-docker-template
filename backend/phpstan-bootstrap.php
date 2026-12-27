<?php

declare(strict_types=1);
use app\stubs\Application;
use yii\BaseYii;
use yii\di\Container;

// What the entry points set up before the app runs, so PHPStan knows Yii. It never runs the
// configuration, so it reads no environment variables.

defined('YII_DEBUG') || define('YII_DEBUG', true);
defined('YII_ENV') || define('YII_ENV', 'test');

require_once __DIR__ . '/vendor/autoload.php';

// vendor/yiisoft/yii2/Yii.php, with Yii::$app typed: the app is set before any of its code runs,
// and holds the components config/ defines (stubs/Application.php), so code reads Yii::$app->db.
require_once __DIR__ . '/vendor/yiisoft/yii2/BaseYii.php';

final class Yii extends BaseYii
{
    /** @var Application */
    public static $app;
}

spl_autoload_register(Yii::autoload(...), true, true);
Yii::$classMap = require __DIR__ . '/vendor/yiisoft/yii2/classes.php';
Yii::$container = new Container();
