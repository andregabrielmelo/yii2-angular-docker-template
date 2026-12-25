<?php

declare(strict_types=1);

namespace app\modules\users\requests;

use app\domain\users\Role;
use app\domain\users\UserStatus;
use OpenApi\Spec as OAS;

/**
 * PUT/PATCH /api/users/{id}: any of these. A password ends the user's sessions, as does
 * status `disabled`.
 */
#[OAS\Schema(
    type: 'object',
    properties: [
        new OAS\Property(property: 'name', schema: new OAS\Schema(type: 'string', maxLength: 100)),
        new OAS\Property(property: 'email', schema: new OAS\Schema(type: 'string', format: 'email', maxLength: 255)),
        new OAS\Property(property: 'password', schema: new OAS\Schema(type: 'string', format: 'password', minLength: 8, maxLength: 72)),
        new OAS\Property(property: 'status', schema: new OAS\Schema(type: 'string', enum: [UserStatus::class])),
        new OAS\Property(property: 'role', schema: new OAS\Schema(type: 'string', enum: [Role::class])),
        new OAS\Property(property: 'version', schema: new OAS\Schema(description: 'The version read: a stale one is a 409.', type: 'integer')),
    ],
)]
final class UpdateUserRequest {}
