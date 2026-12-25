<?php

declare(strict_types=1);

namespace app\modules\auth\requests;

use OpenApi\Spec as OAS;
use yii\base\Model;

#[OAS\Schema(type: 'object', required: ['name', 'email', 'password'])]
final class RegisterRequest extends Model
{
    #[OAS\Property(schema: new OAS\Schema(type: 'string'))]
    public mixed $name = null;
    #[OAS\Property(schema: new OAS\Schema(type: 'string', format: 'email'))]
    public mixed $email = null;
    #[OAS\Property(schema: new OAS\Schema(type: 'string', format: 'password', minLength: 8, maxLength: 72))]
    public mixed $password = null;

    public function rules(): array
    {
        return [
            // Only the types: the User model checks the values (all at once, with its own rules).
            [['name', 'email', 'password'], 'string'],
        ];
    }
}
