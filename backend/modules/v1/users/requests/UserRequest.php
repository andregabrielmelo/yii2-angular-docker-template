<?php

declare(strict_types=1);

namespace app\modules\v1\users\requests;

use yii\base\Model;

/**
 * What an admin sends to create a user (POST /api/users) or change one (PATCH /api/users/{id}),
 * where a field left out stays as it is.
 */
final class UserRequest extends Model
{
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
            [['roles'], 'safe'],
        ];
    }

    /**
     * The attributes UserService sets on the User, as sent.
     *
     * @return array<string, mixed>
     */
    public function userAttributes(): array
    {
        return array_filter(['name' => $this->name, 'email' => $this->email, 'status' => $this->status], static fn(mixed $value): bool => $value !== null);
    }

    public function password(): ?string
    {
        return is_string($this->password) ? $this->password : null;
    }
}
