<?php

declare(strict_types=1);

namespace app\domain\users\queries;

use app\core\behaviors\SoftDeleteQueryBehavior;
use app\domain\users\enums\UserStatus;
use app\domain\users\models\User;
use Override;
use yii\db\ActiveQuery;

/**
 * User::find()'s query, with the scopes the account flows use, and SoftDeleteQueryBehavior's:
 *
 * ```php
 * User::find()->notDeleted()->byEmail($email)->one();
 * User::find()->active()->andWhere(['id' => $id])->one();
 * ```
 *
 * @template T of User = User
 * @extends ActiveQuery<T>
 *
 * @method $this notDeleted() users who aren't deleted (SoftDeleteQueryBehavior)
 * @method $this deleted() only deleted users (SoftDeleteQueryBehavior)
 */
final class UserActiveQuery extends ActiveQuery
{
    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function behaviors(): array
    {
        return [SoftDeleteQueryBehavior::NAME => SoftDeleteQueryBehavior::class];
    }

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
