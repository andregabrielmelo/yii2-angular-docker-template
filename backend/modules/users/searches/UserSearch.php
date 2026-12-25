<?php

declare(strict_types=1);

namespace app\modules\users\searches;

use app\core\base\SearchModel;
use app\core\db\ActiveQuery;
use app\domain\users\Role;
use app\domain\users\User;
use app\domain\users\UserStatus;
use yii\db\Query;

use function is_string;

/**
 * The users list: `q` searches name and email; filters `status` and `role`.
 *
 * @extends SearchModel<User>
 */
final class UserSearch extends SearchModel
{
    public mixed $status = null;
    public mixed $role = null;

    public function modelClass(): string
    {
        return User::class;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            [['status'], 'in', 'range' => UserStatus::values()],
            [['role'], 'in', 'range' => Role::values()],
        ];
    }

    protected function applySearch(ActiveQuery $query, string $term): void
    {
        $query->andWhere($this->unaccentLike(['name', 'email'], $term));
    }

    protected function applyFilters(ActiveQuery $query): void
    {
        $query->andFilterWhere(['status' => $this->status]);
        if (is_string($this->role) && $this->role !== '') {
            // auth_assignment.user_id is text (Yii's schema).
            $query->andWhere(['in', 'CAST(id AS varchar)', new Query()
                ->select('user_id')
                ->from('{{%auth_assignment}}')
                ->where(['item_name' => $this->role])]);
        }
    }
}
