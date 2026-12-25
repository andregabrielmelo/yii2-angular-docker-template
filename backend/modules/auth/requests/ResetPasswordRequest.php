<?php

declare(strict_types=1);

namespace app\modules\auth\requests;

use OpenApi\Spec as OAS;
use yii\base\Model;

#[OAS\Schema(type: 'object', required: ['token', 'password'])]
final class ResetPasswordRequest extends Model
{
    #[OAS\Property(schema: new OAS\Schema(description: 'The token from the email link.', type: 'string'))]
    public mixed $token = null;
    #[OAS\Property(schema: new OAS\Schema(type: 'string', format: 'password', minLength: 8, maxLength: 72))]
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
