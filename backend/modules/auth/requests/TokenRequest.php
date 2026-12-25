<?php

declare(strict_types=1);

namespace app\modules\auth\requests;

use OpenApi\Spec as OAS;
use yii\base\Model;

/**
 * A token from an email link (confirm-email).
 */
#[OAS\Schema(description: 'A token from an email link (confirm-email).', type: 'object', required: ['token'])]
final class TokenRequest extends Model
{
    #[OAS\Property(schema: new OAS\Schema(description: 'The token from the email link.', type: 'string'))]
    public mixed $token = null;

    public function rules(): array
    {
        return [
            [['token'], 'required'],
            [['token'], 'string', 'max' => 128],
        ];
    }
}
