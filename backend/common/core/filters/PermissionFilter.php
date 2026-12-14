<?php

declare(strict_types=1);

namespace common\core\filters;

use Yii;
use yii\base\ActionFilter;
use yii\di\Instance;
use yii\web\ForbiddenHttpException;
use yii\web\User;

/**
 * Requires a permission per action, for controllers that aren't an ActiveController:
 *
 * ```php
 * 'permissions' => ['class' => PermissionFilter::class, 'permissions' => ['export' => 'reports:read']],
 * ```
 *
 * Actions not listed are allowed. Runs after the authenticator, so a guest gets a 401 first.
 */
final class PermissionFilter extends ActionFilter
{
    /** @var array<string, string> action id => permission */
    public array $permissions = [];

    public function beforeAction($action): bool
    {
        $permission = $this->permissions[$action->id] ?? null;
        if ($permission !== null && !Instance::ensure('user', User::class)->can($permission)) {
            throw new ForbiddenHttpException(Yii::t('app/error', 'You are not allowed to do this.'));
        }

        return parent::beforeAction($action);
    }
}
