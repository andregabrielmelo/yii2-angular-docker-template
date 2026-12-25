<?php

declare(strict_types=1);

namespace app\modules\users\requests;

use OpenApi\Spec as OAS;

/**
 * PATCH /api/users/me.
 */
#[OAS\Schema(
    type: 'object',
    properties: [
        new OAS\Property(property: 'name', schema: new OAS\Schema(type: 'string', maxLength: 100)),
        new OAS\Property(property: 'version', schema: new OAS\Schema(type: 'integer')),
    ],
)]
final class UpdateProfileRequest {}
