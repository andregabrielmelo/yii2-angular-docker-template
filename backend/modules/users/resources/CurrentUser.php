<?php

declare(strict_types=1);

namespace app\modules\users\resources;

use OpenApi\Spec as OAS;

/**
 * GET /api/users/me: the user, with their role and permissions always present.
 */
#[OAS\Schema(
    type: 'object',
    required: ['role', 'permissions'],
    allOf: [new OAS\Schema(ref: '#/components/schemas/User')],
)]
final class CurrentUser {}
