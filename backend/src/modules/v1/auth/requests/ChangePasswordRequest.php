<?php

declare(strict_types=1);

namespace app\modules\v1\auth\requests;

use yii\base\Model;

final class ChangePasswordRequest extends Model
{
    public ?string $current_password = null;
    public ?string $password = null;

    public function rules(): array
    {
        return [
            [['current_password', 'password'], 'required'],
            [['current_password', 'password'], 'string'],
        ];
    }
}
