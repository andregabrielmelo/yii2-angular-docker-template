<?php

declare(strict_types=1);

namespace app\modules\auth\resources;

use OpenApi\Spec as OAS;

/**
 * What login, refresh and change-password return (app\core\auth\AccessToken). Browsers get
 * the refresh token as a cookie; cli clients get refresh_token and refresh_expires_at too.
 */
#[OAS\Schema(
    type: 'object',
    properties: [
        new OAS\Property(property: 'access_token', schema: new OAS\Schema(description: 'Send it as `Authorization: Bearer <access_token>`.', type: 'string')),
        new OAS\Property(property: 'token_type', schema: new OAS\Schema(type: 'string', enum: ['Bearer'])),
        new OAS\Property(property: 'expires_in', schema: new OAS\Schema(description: 'Seconds until the access token expires.', type: 'integer', example: 900)),
        new OAS\Property(property: 'refresh_token', schema: new OAS\Schema(description: 'cli clients only.', type: 'string')),
        new OAS\Property(property: 'refresh_expires_at', schema: new OAS\Schema(description: 'cli clients only.', type: 'string', format: 'date-time')),
    ],
    required: ['access_token', 'token_type', 'expires_in'],
)]
final class AccessTokenResponse {}
