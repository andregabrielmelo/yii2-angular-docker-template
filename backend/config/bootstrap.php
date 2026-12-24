<?php

declare(strict_types=1);

/*
 * The path alias shared by the API and the console (and by PHPStan's bootstrap). Classes load through
 * Composer's PSR-4 map; the aliases are for files: views, mail templates, migrations, runtime.
 */

// The applications set @app from their basePath too; this is for code that runs before one exists.
Yii::setAlias('@app', dirname(__DIR__));
