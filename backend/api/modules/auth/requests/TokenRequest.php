<?php

declare(strict_types=1);

namespace api\modules\auth\requests;

use OpenApi\Attributes as OA;
use yii\base\Model;

/**
 * A token from an email link (confirm-email).
 */
#[OA\Schema(required: ['token'], type: 'object')]
final class TokenRequest extends Model
{
    #[OA\Property(description: 'The token from the email link.', type: 'string')]
    public mixed $token = null;

    public function rules(): array
    {
        return [
            [['token'], 'required'],
            [['token'], 'string', 'max' => 128],
        ];
    }
}
