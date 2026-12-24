<?php

declare(strict_types=1);

namespace app\core\openapi;

use OpenApi\Attributes as OA;

/**
 * Responses and parameters shared by the operations (the shared shapes are ProblemDetails and
 * PageMeta): reference them as
 * `#/components/schemas/ProblemDetails`, `#/components/responses/NotFound`,
 * `#/components/parameters/page` (or `ref: Components::NOT_FOUND`).
 */
#[OA\Response(response: 'BadRequest', description: 'The request is malformed, or a link in it is invalid or expired.', content: new OA\MediaType(mediaType: 'application/problem+json', schema: new OA\Schema(ref: '#/components/schemas/ProblemDetails')))]
#[OA\Response(response: 'Unauthorized', description: 'No valid access token (or session, for refresh).', content: new OA\MediaType(mediaType: 'application/problem+json', schema: new OA\Schema(ref: '#/components/schemas/ProblemDetails')))]
#[OA\Response(response: 'Forbidden', description: 'Signed in, but not allowed.', content: new OA\MediaType(mediaType: 'application/problem+json', schema: new OA\Schema(ref: '#/components/schemas/ProblemDetails')))]
#[OA\Response(response: 'NotFound', description: 'No such item.', content: new OA\MediaType(mediaType: 'application/problem+json', schema: new OA\Schema(ref: '#/components/schemas/ProblemDetails')))]
#[OA\Response(response: 'Conflict', description: 'The item changed since it was read (stale `version`).', content: new OA\MediaType(mediaType: 'application/problem+json', schema: new OA\Schema(ref: '#/components/schemas/ProblemDetails')))]
#[OA\Response(response: 'UnsupportedMediaType', description: 'The body must be JSON.', content: new OA\MediaType(mediaType: 'application/problem+json', schema: new OA\Schema(ref: '#/components/schemas/ProblemDetails')))]
#[OA\Response(response: 'ValidationFailed', description: 'Invalid data: `errors` lists the messages of each field.', content: new OA\MediaType(mediaType: 'application/problem+json', schema: new OA\Schema(ref: '#/components/schemas/ProblemDetails')))]
#[OA\Response(
    response: 'TooManyRequests',
    description: 'Too many attempts.',
    headers: [new OA\Header(header: 'Retry-After', description: 'Seconds to wait.', schema: new OA\Schema(type: 'integer'))],
    content: new OA\MediaType(mediaType: 'application/problem+json', schema: new OA\Schema(ref: '#/components/schemas/ProblemDetails')),
)]
#[OA\Parameter(parameter: 'page', name: 'page', description: 'Page number, from 1.', in: 'query', schema: new OA\Schema(type: 'integer', default: 1, minimum: 1))]
#[OA\Parameter(parameter: 'limit', name: 'limit', description: 'Items per page.', in: 'query', schema: new OA\Schema(type: 'integer', default: 20, maximum: 100, minimum: 1))]
#[OA\Parameter(parameter: 'sort', name: 'sort', description: 'Comma-separated attributes, `-` for descending: `-created_at,name`.', in: 'query', schema: new OA\Schema(type: 'string'))]
#[OA\Parameter(parameter: 'q', name: 'q', description: 'Text search, ignoring case and accents.', in: 'query', schema: new OA\Schema(type: 'string'))]
#[OA\Parameter(parameter: 'fields', name: 'fields', description: 'Comma-separated fields to return (default: all).', in: 'query', schema: new OA\Schema(type: 'string'))]
#[OA\Parameter(parameter: 'id', name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))]
final class Components
{
    public const string BAD_REQUEST = '#/components/responses/BadRequest';
    public const string UNAUTHORIZED = '#/components/responses/Unauthorized';
    public const string FORBIDDEN = '#/components/responses/Forbidden';
    public const string NOT_FOUND = '#/components/responses/NotFound';
    public const string CONFLICT = '#/components/responses/Conflict';
    public const string UNSUPPORTED_MEDIA_TYPE = '#/components/responses/UnsupportedMediaType';
    public const string VALIDATION_FAILED = '#/components/responses/ValidationFailed';
    public const string TOO_MANY_REQUESTS = '#/components/responses/TooManyRequests';
}
