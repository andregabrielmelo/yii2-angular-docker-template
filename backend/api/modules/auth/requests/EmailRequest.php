<?php

declare(strict_types=1);

namespace api\modules\auth\requests;

use OpenApi\Attributes as OA;
use yii\base\Model;

/**
 * An email address (resend-confirmation, forgot-password).
 */
#[OA\Schema(required: ['email'], type: 'object')]
final class EmailRequest extends Model
{
    #[OA\Property(type: 'string', format: 'email')]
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
