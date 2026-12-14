<?php

declare(strict_types=1);

namespace api\modules\users\requests;

use common\domain\users\Role;
use common\domain\users\UserStatus;
use OpenApi\Attributes as OA;

/**
 * PUT/PATCH /api/users/{id}: any of these. A password ends the user's sessions, as does
 * status `disabled`.
 */
#[OA\Schema(
    properties: [
        new OA\Property(property: 'name', type: 'string', maxLength: 100),
        new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 255),
        new OA\Property(property: 'password', type: 'string', format: 'password', maxLength: 72, minLength: 8),
        new OA\Property(property: 'status', type: 'string', enum: UserStatus::class),
        new OA\Property(property: 'role', type: 'string', enum: Role::class),
        new OA\Property(property: 'version', description: 'The version read: a stale one is a 409.', type: 'integer'),
    ],
    type: 'object',
)]
final class UpdateUserRequest {}
