<?php

declare(strict_types=1);

namespace api\modules\users\resources;

use OpenApi\Attributes as OA;

/**
 * A page of users (common\core\rest\Serializer's list shape).
 */
#[OA\Schema(
    required: ['items', 'total', '_meta'],
    properties: [
        new OA\Property(property: 'items', type: 'array', items: new OA\Items(ref: '#/components/schemas/User')),
        new OA\Property(property: 'total', type: 'integer'),
        new OA\Property(property: '_meta', ref: '#/components/schemas/PageMeta'),
    ],
    type: 'object',
)]
final class UserPage {}
