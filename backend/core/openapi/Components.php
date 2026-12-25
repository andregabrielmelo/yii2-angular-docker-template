<?php

declare(strict_types=1);

namespace app\core\openapi;

use OpenApi\Spec as OAS;

/**
 * Responses and parameters shared by the operations (the shared shapes are ProblemDetails and
 * PageMeta): reference them as
 * `#/components/schemas/ProblemDetails`, `#/components/responses/NotFound`,
 * `#/components/parameters/page` (or `ref: Components::NOT_FOUND`).
 */
#[OAS\Response(description: 'The request is malformed, or a link in it is invalid or expired.', content: new OAS\MediaType(mediaType: 'application/problem+json', schema: new OAS\Schema(ref: '#/components/schemas/ProblemDetails')), component: 'BadRequest')]
#[OAS\Response(description: 'No valid access token (or session, for refresh).', content: new OAS\MediaType(mediaType: 'application/problem+json', schema: new OAS\Schema(ref: '#/components/schemas/ProblemDetails')), component: 'Unauthorized')]
#[OAS\Response(description: 'Signed in, but not allowed.', content: new OAS\MediaType(mediaType: 'application/problem+json', schema: new OAS\Schema(ref: '#/components/schemas/ProblemDetails')), component: 'Forbidden')]
#[OAS\Response(description: 'No such item.', content: new OAS\MediaType(mediaType: 'application/problem+json', schema: new OAS\Schema(ref: '#/components/schemas/ProblemDetails')), component: 'NotFound')]
#[OAS\Response(description: 'The item changed since it was read (stale `version`).', content: new OAS\MediaType(mediaType: 'application/problem+json', schema: new OAS\Schema(ref: '#/components/schemas/ProblemDetails')), component: 'Conflict')]
#[OAS\Response(description: 'The body must be JSON.', content: new OAS\MediaType(mediaType: 'application/problem+json', schema: new OAS\Schema(ref: '#/components/schemas/ProblemDetails')), component: 'UnsupportedMediaType')]
#[OAS\Response(description: 'Invalid data: `errors` lists the messages of each field.', content: new OAS\MediaType(mediaType: 'application/problem+json', schema: new OAS\Schema(ref: '#/components/schemas/ProblemDetails')), component: 'ValidationFailed')]
#[OAS\Response(
    description: 'Too many attempts.',
    headers: [new OAS\Header(header: 'Retry-After', description: 'Seconds to wait.', schema: new OAS\Schema(type: 'integer'))],
    content: new OAS\MediaType(mediaType: 'application/problem+json', schema: new OAS\Schema(ref: '#/components/schemas/ProblemDetails')),
    component: 'TooManyRequests',
)]
#[OAS\Parameter(name: 'page', in: 'query', description: 'Page number, from 1.', schema: new OAS\Schema(type: 'integer', minimum: 1, default: 1), component: 'page')]
#[OAS\Parameter(name: 'limit', in: 'query', description: 'Items per page.', schema: new OAS\Schema(type: 'integer', minimum: 1, maximum: 100, default: 20), component: 'limit')]
#[OAS\Parameter(name: 'sort', in: 'query', description: 'Comma-separated attributes, `-` for descending: `-created_at,name`.', schema: new OAS\Schema(type: 'string'), component: 'sort')]
#[OAS\Parameter(name: 'q', in: 'query', description: 'Text search, ignoring case and accents.', schema: new OAS\Schema(type: 'string'), component: 'q')]
#[OAS\Parameter(name: 'fields', in: 'query', description: 'Comma-separated fields to return (default: all).', schema: new OAS\Schema(type: 'string'), component: 'fields')]
#[OAS\Parameter(name: 'id', in: 'path', required: true, schema: new OAS\Schema(type: 'integer'), component: 'id')]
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
