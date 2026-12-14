<?php

declare(strict_types=1);

namespace api\modules\auth;

use Override;

/**
 * Sign-up, sign-in and the password flows: /api/auth/*.
 */
final class Module extends \yii\base\Module
{
    #[Override]
    public $controllerNamespace = 'api\modules\auth\controllers';
}
