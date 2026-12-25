<?php

declare(strict_types=1);

namespace app\core\openapi;

use OpenApi\Spec as OAS;

/**
 * The body of every error response (app\\core\\web\\ResponseHandler).
 */
#[OAS\Schema(
    description: 'RFC 9457 problem details: every error response.',
    type: 'object',
    properties: [
        new OAS\Property(property: 'type', schema: new OAS\Schema(type: 'string', example: 'about:blank')),
        new OAS\Property(property: 'title', schema: new OAS\Schema(type: 'string', example: 'Unprocessable entity')),
        new OAS\Property(property: 'status', schema: new OAS\Schema(type: 'integer', example: 422)),
        new OAS\Property(property: 'detail', schema: new OAS\Schema(description: 'For people: translated, safe to show.', type: 'string', example: 'The data is invalid.')),
        new OAS\Property(property: 'code', schema: new OAS\Schema(description: 'For programs: validation_failed, stale_record, email_not_confirmed, or the status in snake case (not_found, forbidden...)', type: 'string', example: 'validation_failed')),
        new OAS\Property(property: 'requestId', schema: new OAS\Schema(description: 'The X-Request-ID of the request, also in the logs.', type: 'string')),
        new OAS\Property(
            property: 'errors',
            schema: new OAS\Schema(description: 'Messages for each invalid field (422 only).', type: 'object', additionalProperties: new OAS\Schema\AdditionalProperties(type: 'array', items: new OAS\Schema\Items(type: 'string')), example: ['email' => ['Email is not a valid email address.']]),
        ),
    ],
    required: ['type', 'title', 'status', 'detail', 'code', 'requestId'],
    component: 'ProblemDetails',
)]
final class ProblemDetails {}
