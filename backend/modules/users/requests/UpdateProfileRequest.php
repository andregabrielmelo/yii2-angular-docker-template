<?php

declare(strict_types=1);

namespace app\modules\users\requests;

use OpenApi\Attributes as OA;

/**
 * PATCH /api/users/me.
 */
#[OA\Schema(
    properties: [
        new OA\Property(property: 'name', type: 'string', maxLength: 100),
        new OA\Property(property: 'version', type: 'integer'),
    ],
    type: 'object',
)]
final class UpdateProfileRequest {}
