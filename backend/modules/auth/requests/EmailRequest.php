<?php

declare(strict_types=1);

namespace app\modules\auth\requests;

use OpenApi\Spec as OAS;
use yii\base\Model;

/**
 * An email address (resend-confirmation, forgot-password).
 */
#[OAS\Schema(description: 'An email address (resend-confirmation, forgot-password).', type: 'object', required: ['email'])]
final class EmailRequest extends Model
{
    #[OAS\Property(schema: new OAS\Schema(type: 'string', format: 'email'))]
    public mixed $email = null;

    public function rules(): array
    {
        return [
            [['email'], 'required'],
            [['email'], 'string', 'max' => 255],
            [['email'], 'email'],
        ];
    }
}
