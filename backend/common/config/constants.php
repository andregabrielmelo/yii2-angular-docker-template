<?php

declare(strict_types=1);

/*
 * YII_DEBUG and YII_ENV, from the environment. Loaded by every entry point after Composer's
 * autoloader and before Yii.php, which would otherwise default them. Without the variables the
 * app runs as production: no debug output, no development modules.
 */

use common\core\helpers\Env;

if (!defined('YII_DEBUG')) {
    define('YII_DEBUG', Env::bool('YII_DEBUG', false));
}
if (!defined('YII_ENV')) {
    define('YII_ENV', Env::string('YII_ENV', 'prod'));
}
