<?php

declare(strict_types=1);

namespace app\core\filters;

use Yii;
use yii\base\ActionFilter;
use yii\di\Instance;
use yii\web\Request;
use yii\web\UnsupportedMediaTypeHttpException;

/**
 * Accepts only requests whose body is declared JSON (Content-Type: application/json), with a
 * 415 otherwise. Endpoints that act on a cookie use it as CSRF protection: an HTML form on
 * another site can't send that content type, and a script can't without a CORS preflight,
 * which the API refuses.
 */
final class RequireJsonFilter extends ActionFilter
{
    public function beforeAction($action): bool
    {
        $contentType = strtolower(Instance::ensure('request', Request::class)->getContentType());
        if (!str_starts_with($contentType, 'application/json')) {
            throw new UnsupportedMediaTypeHttpException(Yii::t('app/error', 'Send the request body as JSON.'));
        }

        return parent::beforeAction($action);
    }
}
