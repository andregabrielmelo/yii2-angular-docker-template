<?php

declare(strict_types=1);

/*
 * Path aliases shared by every application (and by PHPStan's bootstrap). Classes load through
 * Composer's PSR-4 map; the aliases are for files: views, mail templates, migrations, runtime.
 */

Yii::setAlias('@common', dirname(__DIR__));
Yii::setAlias('@api', dirname(__DIR__, 2) . '/api');
Yii::setAlias('@console', dirname(__DIR__, 2) . '/console');
