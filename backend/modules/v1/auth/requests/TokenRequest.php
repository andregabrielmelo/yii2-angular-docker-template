<?php

declare(strict_types=1);

namespace app\modules\v1\auth\requests;

use yii\base\Model;

/**
 * A token from an email link (confirm-email).
 */
final class TokenRequest extends Model
{
    public ?string $token = null;

    public function rules(): array
    {
        return [
            [['token'], 'required'],
            [['token'], 'string', 'max' => 128],
        ];
    }
}
