<?php

declare(strict_types=1);

/*
 * For PHPStan only (yii2-extensions/phpstan's yii2.config_path in phpstan.neon): the classes of
 * the components config/ defines, and the behaviors each model attaches, so PHPStan
 * types Yii::$app->jwt and $user->softDelete(). It describes types, not a running app: it reads
 * no environment variable and connects to nothing, so it can't reuse config/common.php and
 * config/web.php, whose env() calls throw when a variable isn't set (ADR 003). Keep it in step
 * with them. Dev tooling, so it lives in tools/ and stays out of the production image (ADR 005).
 */

use app\core\auth\Jwt;
use app\core\behaviors\SoftDeleteBehavior;
use app\core\components\RequestId;
use app\domain\users\models\User;
use yii\caching\CacheInterface;
use yii\db\Connection;
use yii\rbac\DbManager;
use yii\symfonymailer\Mailer;
use yii\web\User as WebUser;

return [
    'components' => [
        // ApcCache in web.php, ArrayCache in console.php: code only relies on the interface.
        'cache' => ['class' => CacheInterface::class],
        'authManager' => ['class' => DbManager::class],
        'db' => ['class' => Connection::class],
        'jwt' => ['class' => Jwt::class],
        'mailer' => ['class' => Mailer::class],
        'requestId' => ['class' => RequestId::class],
        'user' => ['class' => WebUser::class, 'identityClass' => User::class],
    ],
    'params' => [
        'languages' => ['en-US'],
        'appUrl' => '',
    ],
    // Owner class => the behaviors its behaviors() attaches. Not the query classes: the
    // behavior's own return type (ActiveQuery<ActiveRecord>) would replace their @method $this.
    // Nor the test models (tests/Support/App), which use @mixin: the tests aren't part of the app.
    'behaviors' => [
        User::class => [SoftDeleteBehavior::class],
    ],
];
