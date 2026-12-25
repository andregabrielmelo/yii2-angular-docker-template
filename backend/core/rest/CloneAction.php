<?php

declare(strict_types=1);

namespace app\core\rest;

use app\core\behaviors\CloneableBehavior;
use app\core\db\ActiveRecord;
use app\core\exceptions\ValidationException;
use Yii;
use yii\base\InvalidConfigException;
use yii\base\Model;
use yii\di\Instance;
use yii\helpers\Url;
use yii\rest\Action;
use yii\web\Request;
use yii\web\Response;
use yii\web\UnprocessableEntityHttpException;

use function is_array;

/**
 * `POST /<resource>/{id}/clone`: copies the record with its CloneableBehavior and answers 201
 * with the copy and its Location. The body's attributes (safe in $scenario) are set on the copy,
 * so a client can rename it in the same request. ActiveController adds it when $cloneable is on.
 */
final class CloneAction extends Action
{
    public string $scenario = Model::SCENARIO_DEFAULT;

    /** The action whose URL goes in the Location header. */
    public string $viewAction = 'view';

    /**
     * @throws ValidationException
     * @throws UnprocessableEntityHttpException when a beforeClone handler cancelled it
     */
    public function run(string $id): ActiveRecord
    {
        $model = $this->findModel($id);
        if (!$model instanceof ActiveRecord) {
            throw new InvalidConfigException(self::class . ' needs an ' . ActiveRecord::class . '.');
        }
        if ($this->checkAccess !== null) {
            ($this->checkAccess)($this->id, $model);
        }
        $behavior = null;
        foreach ($model->getBehaviors() as $attached) {
            if ($attached instanceof CloneableBehavior) {
                $behavior = $attached;
            }
        }
        if (!$behavior instanceof CloneableBehavior) {
            throw new InvalidConfigException($model::class . ' has no ' . CloneableBehavior::class . '.');
        }

        $body = Instance::ensure('request', Request::class)->getBodyParams();
        /** @var array<string, mixed> $attributes */
        $attributes = is_array($body) ? $body : [];
        $copy = $behavior->cloneRecord($attributes, $this->scenario);
        if (!$copy instanceof ActiveRecord) {
            throw new UnprocessableEntityHttpException(Yii::t('app/error', 'This item can\'t be copied.'));
        }

        $response = Instance::ensure('response', Response::class);
        $response->setStatusCode(201);
        $key = implode(',', array_map(strval(...), array_values($copy->getPrimaryKey(true))));
        $response->getHeaders()->set('Location', Url::toRoute([$this->viewAction, 'id' => $key], true));

        return $copy;
    }
}
