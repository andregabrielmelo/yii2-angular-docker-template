<?php

declare(strict_types=1);

namespace app\modules\auth;

use Override;

/**
 * Sign-up, sign-in and the password flows: /api/auth/*.
 */
final class Module extends \yii\base\Module
{
    #[Override]
    public $controllerNamespace = 'app\modules\auth\controllers';
}
