<?php

declare(strict_types=1);

namespace app\modules\users;

use Override;

/**
 * The signed-in user's own account (/api/users/me) and the users admin (/api/users).
 */
final class Module extends \yii\base\Module
{
    #[Override]
    public $controllerNamespace = 'app\modules\users\controllers';
}
