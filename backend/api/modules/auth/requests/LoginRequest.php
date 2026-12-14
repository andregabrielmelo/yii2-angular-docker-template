<?php

declare(strict_types=1);

namespace api\modules\auth\requests;

use yii\base\Model;

final class LoginRequest extends Model
{
    /** Browsers get the refresh token as a cookie; `cli` clients get it in the body. */
    public const string CLIENT_CLI = 'cli';

    public mixed $email = null;
    public mixed $password = null;
    public mixed $client = null;

    public function rules(): array
    {
        return [
            [['email', 'password'], 'required'],
            [['email', 'password'], 'string'],
            [['client'], 'in', 'range' => [self::CLIENT_CLI]],
        ];
    }

    public function isCli(): bool
    {
        return $this->client === self::CLIENT_CLI;
    }
}
