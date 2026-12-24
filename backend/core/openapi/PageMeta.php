<?php

declare(strict_types=1);

namespace app\core\openapi;

use OpenApi\Attributes as OA;

/**
 * The `_meta` of a list response (app\\core\\rest\\Serializer).
 */
#[OA\Schema(
    schema: 'PageMeta',
    required: ['totalCount', 'pageCount', 'currentPage', 'perPage'],
    properties: [
        new OA\Property(property: 'totalCount', type: 'integer'),
        new OA\Property(property: 'pageCount', type: 'integer'),
        new OA\Property(property: 'currentPage', description: 'From 1.', type: 'integer'),
        new OA\Property(property: 'perPage', type: 'integer'),
    ],
    type: 'object',
)]
final class PageMeta {}
