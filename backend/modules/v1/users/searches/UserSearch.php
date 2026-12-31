<?php

declare(strict_types=1);

namespace app\modules\v1\users\searches;

use app\core\base\SearchModel;
use app\domain\users\enums\Role;
use app\domain\users\enums\UserStatus;
use app\domain\users\models\User;
use Override;
use yii\data\ActiveDataProvider;
use yii\db\ActiveQuery;
use yii\db\Query;

/**
 * The users list: `q` searches name and email (ignoring case); filters `status`, and `role`
 * (users who have that role, among others).
 *
 * @extends SearchModel<User>
 */
final class UserSearch extends SearchModel
{
    /** A status's value from the query string; the rules check it. */
    public mixed $status = null;
    /** A role's value from the query string; the rules check it. */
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

    #[Override]
    public function search(array $params): ActiveDataProvider
    {
        $dataProvider = parent::search($params);
        /** @var ActiveQuery<User> $query parent::search() built it from User::find() */
        $query = $dataProvider->query;
        $tableName = User::tableName();

        $query->andFilterWhere(["$tableName.status" => $this->status]);
        if (is_string($this->role) && $this->role !== '') {
            // auth_assignment.user_id is text (Yii's schema).
            $query->andWhere(['in', "CAST($tableName.id AS varchar)", new Query()
                ->select('user_id')
                ->from('{{%auth_assignment}}')
                ->where(['item_name' => $this->role])]);
        }

        return $dataProvider;
    }

    protected function searchColumns(): array
    {
        return ['name', 'email'];
    }
}
