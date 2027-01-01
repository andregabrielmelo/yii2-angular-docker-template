<?php

declare(strict_types=1);

namespace app\modules\v1\auth\requests;

use yii\base\Model;

final class LoginRequest extends Model
{
    public ?string $email = null;
    public ?string $password = null;

    public function rules(): array
    {
        return [
            [['email', 'password'], 'required'],
            [['email', 'password'], 'string'],
        ];
    }
}
