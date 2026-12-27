<?php

declare(strict_types=1);

namespace app\modules\v1;

use app\modules\v1\auth\controllers\AuthController;
use app\modules\v1\users\controllers\MeController;
use app\modules\v1\users\controllers\UsersController;
use Override;
use yii\base\Module as YiiModule;

/**
 * The API's endpoints. Each feature keeps its code in a folder of its own (auth/, users/), and
 * its controllers are listed here: routes are `v1/<controller>/<action>` (config/routes.php).
 */
final class Module extends YiiModule
{
    /** @var array<string, class-string> */
    #[Override]
    public $controllerMap = [
        'auth' => AuthController::class,
        'me' => MeController::class,
        'users' => UsersController::class,
    ];
}
