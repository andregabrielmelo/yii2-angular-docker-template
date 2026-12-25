<?php

declare(strict_types=1);

namespace app\modules\users;

use Override;
use yii\base\Module as YiiModule;

/**
 * The signed-in user's own account (/api/users/me) and the users admin (/api/users).
 */
final class Module extends YiiModule
{
    #[Override]
    public $controllerNamespace = 'app\modules\users\controllers';
}
