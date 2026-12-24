<?php

declare(strict_types=1);

namespace app\core\openapi;

use OpenApi\Attributes as OA;

/**
 * The body of every error response (app\\core\\web\\ResponseHandler).
 */
#[OA\Schema(
    schema: 'ProblemDetails',
    description: 'RFC 9457 problem details: every error response.',
    required: ['type', 'title', 'status', 'detail', 'code', 'requestId'],
    properties: [
        new OA\Property(property: 'type', type: 'string', example: 'about:blank'),
        new OA\Property(property: 'title', type: 'string', example: 'Unprocessable entity'),
        new OA\Property(property: 'status', type: 'integer', example: 422),
        new OA\Property(property: 'detail', description: 'For people: translated, safe to show.', type: 'string', example: 'The data is invalid.'),
        new OA\Property(property: 'code', description: 'For programs: validation_failed, not_found, invalid_credentials...', type: 'string', example: 'validation_failed'),
        new OA\Property(property: 'requestId', description: 'The X-Request-ID of the request, also in the logs.', type: 'string'),
        new OA\Property(
            property: 'errors',
            description: 'Messages for each invalid field (422 only).',
            type: 'object',
            example: ['email' => ['Email is not a valid email address.']],
            additionalProperties: new OA\AdditionalProperties(type: 'array', items: new OA\Items(type: 'string')),
        ),
    ],
    type: 'object',
)]
final class ProblemDetails {}
