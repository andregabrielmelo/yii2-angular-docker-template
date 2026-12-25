<?php

declare(strict_types=1);

namespace app\modules\users\resources;

use OpenApi\Spec as OAS;

/**
 * A page of users (app\core\rest\Serializer's list shape).
 */
#[OAS\Schema(
    type: 'object',
    properties: [
        new OAS\Property(property: 'items', schema: new OAS\Schema(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/User'))),
        new OAS\Property(property: 'total', schema: new OAS\Schema(type: 'integer')),
        new OAS\Property(property: '_meta', schema: new OAS\Schema(ref: '#/components/schemas/PageMeta')),
    ],
    required: ['items', 'total', '_meta'],
)]
final class UserPage {}
