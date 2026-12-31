<?php

declare(strict_types=1);

namespace app\stubs;

use app\core\auth\Jwt;
use app\core\components\RequestId;
use app\domain\users\models\User;
use yii\caching\CacheInterface;
use yii\rbac\DbManager;

/**
 * For PHPStan only (phpstan.neon's scanFiles; nothing loads it): the type phpstan-bootstrap.php
 * gives Yii::$app. It is the web application with the components config/ defines, so code reads
 * them as `Yii::$app->jwt`, with their types. Add a component here when you add one to config/.
 *
 * @extends \yii\web\Application<User>
 *
 * @property-read DbManager $authManager
 * @property-read CacheInterface $cache
 * @property-read Jwt $jwt
 * @property-read RequestId $requestId
 */
abstract class Application extends \yii\web\Application {}
