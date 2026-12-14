<?php

declare(strict_types=1);

namespace api\modules\auth\requests;

use yii\base\Model;

final class ResetPasswordRequest extends Model
{
    public mixed $token = null;
    public mixed $password = null;

    public function rules(): array
    {
        return [
            [['token', 'password'], 'required'],
            [['token'], 'string', 'max' => 128],
            [['password'], 'string'],
        ];
    }
}
