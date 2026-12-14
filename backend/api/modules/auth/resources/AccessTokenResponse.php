<?php

declare(strict_types=1);

namespace api\modules\auth\resources;

use OpenApi\Attributes as OA;

/**
 * What login, refresh and change-password return (common\core\auth\AccessToken). Browsers get
 * the refresh token as a cookie; cli clients get refresh_token and refresh_expires_at too.
 */
#[OA\Schema(
    required: ['access_token', 'token_type', 'expires_in'],
    properties: [
        new OA\Property(property: 'access_token', description: 'Send it as `Authorization: Bearer <access_token>`.', type: 'string'),
        new OA\Property(property: 'token_type', type: 'string', enum: ['Bearer']),
        new OA\Property(property: 'expires_in', description: 'Seconds until the access token expires.', type: 'integer', example: 900),
        new OA\Property(property: 'refresh_token', description: 'cli clients only.', type: 'string'),
        new OA\Property(property: 'refresh_expires_at', description: 'cli clients only.', type: 'string', format: 'date-time'),
    ],
    type: 'object',
)]
final class AccessTokenResponse {}
