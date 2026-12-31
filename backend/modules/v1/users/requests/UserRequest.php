<?php

declare(strict_types=1);

namespace app\modules\v1\users\requests;

use yii\base\Model;

/**
 * What an admin sends to create a user (POST /api/v1/users) or change one (PATCH /api/v1/users/{id}),
 * where a field left out stays as it is.
 */
final class UserRequest extends Model
{
    // mixed: load() assigns whatever the client sent before rules() run, and a typed property
    // would turn a wrong type into a TypeError (a 500) instead of a 422.
    public mixed $name = null;
    public mixed $email = null;
    public mixed $status = null;
    public mixed $password = null;
    public mixed $roles = null;

    public function rules(): array
    {
        return [
            // Only the types: UserService checks the values, all at once.
            [['name', 'email', 'status', 'password'], 'string'],
            [['roles'], 'each', 'rule' => ['string']],
        ];
    }
}
