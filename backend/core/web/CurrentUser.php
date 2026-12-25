<?php

declare(strict_types=1);

namespace app\core\web;

use Yii;
use yii\base\InvalidConfigException;
use yii\web\Application as WebApplication;

use function is_int;
use function is_string;

/**
 * Who is making the request, for code that also runs outside one (behaviors, logging): null in
 * the console, for guests, and while the app has no user component configured.
 */
final class CurrentUser
{
    public static function id(): int|string|null
    {
        if (!Yii::$app instanceof WebApplication) {
            return null;
        }
        try {
            $id = Yii::$app->getUser()->getId();
        } catch (InvalidConfigException) {
            return null;
        }

        return is_int($id) || is_string($id) ? $id : null;
    }
}
