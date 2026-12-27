<?php

declare(strict_types=1);

namespace app\modules\v1\auth\requests;

use yii\base\Model;

/**
 * An email address (resend-confirmation, forgot-password).
 */
final class EmailRequest extends Model
{
    public ?string $email = null;

    public function rules(): array
    {
        return [
            [['email'], 'required'],
            [['email'], 'string', 'max' => 255],
            [['email'], 'email'],
        ];
    }
}
