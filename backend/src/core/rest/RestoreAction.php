<?php

declare(strict_types=1);

namespace app\core\rest;

use app\core\behaviors\SoftDeleteBehavior;
use Throwable;
use Yii;
use yii\base\Component;
use yii\base\InvalidConfigException;
use yii\db\ActiveRecordInterface;
use yii\rest\Action;
use yii\web\NotFoundHttpException;
use yii\web\ServerErrorHttpException;

/**
 * Restores a soft-deleted record (SoftDeleteBehavior::restore()) and returns it, as
 * yii\rest\DeleteAction deletes one. Opt-in: a controller whose model keeps deleted rows adds it to
 * actions() under NAME with its findModel and checkAccess, and routes `POST .../{id}/restore` to it (ADR 018).
 * Restoring a record that isn't deleted changes nothing.
 */
final class RestoreAction extends Action
{
    /** The id controllers register the action under in actions(). */
    public const string NAME = 'restore';

    /**
     * @throws InvalidConfigException when the model has no SoftDeleteBehavior
     * @throws NotFoundHttpException
     * @throws ServerErrorHttpException when a handler cancelled the restore
     * @throws Throwable
     */
    public function run(string $id): ActiveRecordInterface
    {
        $model = $this->findModel($id);
        if ($this->checkAccess !== null) {
            ($this->checkAccess)($this->id, $model);
        }

        $behavior = null;
        foreach ($model instanceof Component ? $model->getBehaviors() : [] as $attached) {
            if ($attached instanceof SoftDeleteBehavior) {
                $behavior = $attached;
                break;
            }
        }
        if (!$behavior instanceof SoftDeleteBehavior) {
            throw new InvalidConfigException($model::class . ' has no ' . SoftDeleteBehavior::class . '.');
        }
        if (!$behavior->restore()) {
            throw new ServerErrorHttpException(Yii::t('app/error', 'The item couldn\'t be restored.'));
        }

        return $model;
    }
}
