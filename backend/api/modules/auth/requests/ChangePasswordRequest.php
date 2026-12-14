<?php

declare(strict_types=1);

namespace api\modules\auth\requests;

use OpenApi\Attributes as OA;
use yii\base\Model;

#[OA\Schema(required: ['current_password', 'password'], type: 'object')]
final class ChangePasswordRequest extends Model
{
    #[OA\Property(type: 'string', format: 'password')]
    public mixed $current_password = null;
    #[OA\Property(type: 'string', format: 'password', maxLength: 72, minLength: 8)]
    public mixed $password = null;
    #[OA\Property(description: 'cli: return the refresh token in the body instead of a cookie.', type: 'string', enum: ['cli'])]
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
