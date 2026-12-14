<?php

declare(strict_types=1);

namespace api\modules\auth\requests;

use OpenApi\Attributes as OA;
use yii\base\Model;

#[OA\Schema(required: ['name', 'email', 'password'], type: 'object')]
final class RegisterRequest extends Model
{
    #[OA\Property(type: 'string')]
    public mixed $name = null;
    #[OA\Property(type: 'string', format: 'email')]
    public mixed $email = null;
    #[OA\Property(type: 'string', format: 'password', maxLength: 72, minLength: 8)]
    public mixed $password = null;

    public function rules(): array
    {
        return [
            // Only the types: the User model checks the values (all at once, with its own rules).
            [['name', 'email', 'password'], 'string'],
        ];
    }
}
