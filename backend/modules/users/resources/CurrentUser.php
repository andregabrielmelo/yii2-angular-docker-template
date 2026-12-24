<?php

declare(strict_types=1);

namespace app\modules\users\resources;

use OpenApi\Attributes as OA;

/**
 * GET /api/users/me: the user, with their role and permissions always present.
 */
#[OA\Schema(
    required: ['role', 'permissions'],
    type: 'object',
    allOf: [new OA\Schema(ref: '#/components/schemas/User')],
)]
final class CurrentUser {}
