<?php

declare(strict_types=1);

namespace app\core\openapi;

use OpenApi\Spec as OAS;

/**
 * The `_meta` of a list response (app\\core\\rest\\Serializer).
 */
#[OAS\Schema(
    type: 'object',
    properties: [
        new OAS\Property(property: 'totalCount', schema: new OAS\Schema(type: 'integer')),
        new OAS\Property(property: 'pageCount', schema: new OAS\Schema(type: 'integer')),
        new OAS\Property(property: 'currentPage', schema: new OAS\Schema(description: 'From 1.', type: 'integer')),
        new OAS\Property(property: 'perPage', schema: new OAS\Schema(type: 'integer')),
    ],
    required: ['totalCount', 'pageCount', 'currentPage', 'perPage'],
    component: 'PageMeta',
)]
final class PageMeta {}
