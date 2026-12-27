<?php

declare(strict_types=1);

namespace app\modules\v1\auth\requests;

use yii\base\Model;

final class RegisterRequest extends Model
{
    public ?string $name = null;
    public ?string $email = null;
    public ?string $password = null;

    public function rules(): array
    {
        return [
            // Only the types: the User model checks the values (all at once, with its own rules).
            [['name', 'email', 'password'], 'string'],
        ];
    }
}
