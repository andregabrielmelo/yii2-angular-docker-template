<?php

declare(strict_types=1);

namespace api\modules\auth\requests;

use OpenApi\Attributes as OA;
use yii\base\Model;

#[OA\Schema(required: ['token', 'password'], type: 'object')]
final class ResetPasswordRequest extends Model
{
    #[OA\Property(description: 'The token from the email link.', type: 'string')]
    public mixed $token = null;
    #[OA\Property(type: 'string', format: 'password', maxLength: 72, minLength: 8)]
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
