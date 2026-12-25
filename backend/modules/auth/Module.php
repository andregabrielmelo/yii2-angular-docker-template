<?php

declare(strict_types=1);

namespace app\modules\auth;

use Override;
use yii\base\Module as YiiModule;

/**
 * Sign-up, sign-in and the password flows: /api/auth/*.
 */
final class Module extends YiiModule
{
    #[Override]
    public $controllerNamespace = 'app\modules\auth\controllers';
}
