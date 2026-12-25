<?php

declare(strict_types=1);

namespace app\modules\auth\requests;

use OpenApi\Spec as OAS;
use yii\base\Model;

#[OAS\Schema(type: 'object', required: ['current_password', 'password'])]
final class ChangePasswordRequest extends Model
{
    #[OAS\Property(schema: new OAS\Schema(type: 'string', format: 'password'))]
    public mixed $current_password = null;
    #[OAS\Property(schema: new OAS\Schema(type: 'string', format: 'password', minLength: 8, maxLength: 72))]
    public mixed $password = null;
    #[OAS\Property(schema: new OAS\Schema(description: 'cli: return the refresh token in the body instead of a cookie.', type: 'string', enum: ['cli']))]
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
