<?php

declare(strict_types=1);

namespace api\modules\auth\requests;

use yii\base\Model;

/**
 * A token from an email link (confirm-email).
 */
final class TokenRequest extends Model
{
    public mixed $token = null;

    public function rules(): array
    {
        return [
            [['token'], 'required'],
            [['token'], 'string', 'max' => 128],
        ];
    }
}
