<?php

declare(strict_types=1);

namespace app\modules\auth\requests;

use OpenApi\Spec as OAS;
use yii\base\Model;

#[OAS\Schema(type: 'object', required: ['email', 'password'])]
final class LoginRequest extends Model
{
    /** Browsers get the refresh token as a cookie; `cli` clients get it in the body. */
    public const string CLIENT_CLI = 'cli';

    #[OAS\Property(schema: new OAS\Schema(type: 'string', format: 'email'))]
    public mixed $email = null;
    #[OAS\Property(schema: new OAS\Schema(type: 'string', format: 'password'))]
    public mixed $password = null;
    #[OAS\Property(schema: new OAS\Schema(description: 'cli: return the refresh token in the body instead of a cookie.', type: 'string', enum: ['cli']))]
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
