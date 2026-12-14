<?php

declare(strict_types=1);

namespace api\modules\users\requests;

use common\domain\users\Role;
use common\domain\users\UserStatus;
use OpenApi\Attributes as OA;

/**
 * POST /api/users (the User model's admin-create scenario validates it).
 */
#[OA\Schema(
    required: ['name', 'email', 'password'],
    properties: [
        new OA\Property(property: 'name', type: 'string', maxLength: 100),
        new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 255),
        new OA\Property(property: 'password', type: 'string', format: 'password', maxLength: 72, minLength: 8),
        new OA\Property(property: 'status', type: 'string', default: 'inactive', enum: UserStatus::class),
        new OA\Property(property: 'role', type: 'string', default: 'user', enum: Role::class),
    ],
    type: 'object',
)]
final class CreateUserRequest {}
