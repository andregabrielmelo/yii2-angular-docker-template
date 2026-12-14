<?php

declare(strict_types=1);

namespace api\modules\auth\requests;

use OpenApi\Attributes as OA;

/**
 * The body of refresh and logout: empty for browsers (the cookie carries the token), the
 * refresh token for cli clients.
 */
#[OA\Schema(type: 'object')]
final class RefreshRequest
{
    #[OA\Property(description: 'cli clients only: the refresh token from login.', type: 'string')]
    public ?string $refresh_token = null;
}
