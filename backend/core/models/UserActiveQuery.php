<?php

declare(strict_types=1);

namespace app\core\models;

use app\core\db\ActiveQuery;
use app\core\enums\UserStatus;

/**
 * User::find()'s query, with the scopes the account flows use:
 *
 * ```php
 * User::find()->notDeleted()->byEmail($email)->one();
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
        [, $alias] = $this->getTableNameAndAlias();

        return $this->andWhere(["$alias.email" => mb_strtolower(trim($email))]);
    }

    /**
     * Users who can sign in: active and not deleted.
     *
     * @return $this
     */
    public function active(): static
    {
        [, $alias] = $this->getTableNameAndAlias();

        return $this->notDeleted()->andWhere(["$alias.status" => UserStatus::Active->value]);
    }
}
