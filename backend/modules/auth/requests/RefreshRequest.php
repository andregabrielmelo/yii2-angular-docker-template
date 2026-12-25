<?php

declare(strict_types=1);

namespace app\modules\auth\requests;

use OpenApi\Spec as OAS;

/**
 * The body of refresh and logout: empty for browsers (the cookie carries the token), the
 * refresh token for cli clients.
 */
#[OAS\Schema(
    description: 'The body of refresh and logout: empty for browsers (the cookie carries the token), the refresh token for cli clients.',
    type: 'object',
)]
final class RefreshRequest
{
    #[OAS\Property(schema: new OAS\Schema(description: 'cli clients only: the refresh token from login.', type: 'string'))]
    public ?string $refresh_token = null;
}
