<?php

declare(strict_types=1);

namespace app\core\rest;

use Override;
use Yii;
use yii\base\InvalidConfigException;
use yii\di\Instance;
use yii\web\MethodNotAllowedHttpException;
use yii\web\Response;

/**
 * Yii's OptionsAction, but a method the resource doesn't support (PATCH on a collection) throws a
 * 405 instead of answering one with an empty body, so it gets problem details like every error.
 */
final class OptionsAction extends \yii\rest\OptionsAction
{
    /**
     * @param string|null $id
     *
     * @throws MethodNotAllowedHttpException
     * @throws InvalidConfigException
     */
    #[Override]
    public function run($id = null): void
    {
        parent::run($id);
        if (Instance::ensure('response', Response::class)->getStatusCode() === 405) {
            throw new MethodNotAllowedHttpException(Yii::t('app/error', 'This method is not allowed here.'));
        }
    }
}
