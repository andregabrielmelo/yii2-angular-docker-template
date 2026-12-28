<?php

declare(strict_types=1);

namespace app\core\models;

use app\core\enums\UserStatus;
use yii\db\ActiveQuery;

/**
 * User::find()'s query, with the scopes the account flows use:
 *
 * ```php
 * User::find()->byEmail($email)->one();
 * User::find()->active()->andWhere(['id' => $id])->one();
 * ```
 *
 * @template T of User = User
 * @extends ActiveQuery<T>
 */
final class UserActiveQuery extends ActiveQuery
{
    /**
     * The user with this email address, compared as it's stored (trimmed, lowercase).
     *
     * @return $this
     */
    public function byEmail(string $email): static
    {
        return $this->andWhere(['email' => mb_strtolower(trim($email))]);
    }

    /**
     * Users who can sign in: active.
     *
     * @return $this
     */
    public function active(): static
    {
        return $this->andWhere(['status' => UserStatus::Active->value]);
    }
}
