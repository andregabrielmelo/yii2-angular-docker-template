<?php

declare(strict_types=1);

namespace api\modules\auth\requests;

use yii\base\Model;

final class RegisterRequest extends Model
{
    public mixed $name = null;
    public mixed $email = null;
    public mixed $password = null;

    public function rules(): array
    {
        return [
            // Only the types: the User model checks the values (all at once, with its own rules).
            [['name', 'email', 'password'], 'string'],
        ];
    }
}
