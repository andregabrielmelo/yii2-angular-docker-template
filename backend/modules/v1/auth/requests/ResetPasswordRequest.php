<?php

declare(strict_types=1);

namespace app\modules\v1\auth\requests;

use yii\base\Model;

final class ResetPasswordRequest extends Model
{
    public ?string $token = null;
    public ?string $password = null;

    public function rules(): array
    {
        return [
            [['token', 'password'], 'required'],
            [['token'], 'string', 'max' => 128],
            [['password'], 'string'],
        ];
    }
}
