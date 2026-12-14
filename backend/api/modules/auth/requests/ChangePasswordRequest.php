<?php

declare(strict_types=1);

namespace api\modules\auth\requests;

use yii\base\Model;

final class ChangePasswordRequest extends Model
{
    public mixed $current_password = null;
    public mixed $password = null;
    public mixed $client = null;

    public function rules(): array
    {
        return [
            [['current_password', 'password'], 'required'],
            [['current_password', 'password'], 'string'],
            [['client'], 'in', 'range' => [LoginRequest::CLIENT_CLI]],
        ];
    }

    public function isCli(): bool
    {
        return $this->client === LoginRequest::CLIENT_CLI;
    }
}
