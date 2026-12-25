<?php

declare(strict_types=1);

namespace app\core\openapi;

use OpenApi\Spec as OAS;

/**
 * The root of the OpenAPI description. Operations are attributes on the controllers, shapes on
 * the models and request models; Components holds what they share. `./yii openapi/export`
 * writes backend/openapi/openapi.json, which the frontend generates its types from.
 *
 * Every operation needs a bearer token unless it says `security: []`.
 */
#[OAS\OpenApi(version: '3.1.0', security: [new OAS\Security\Requirement(scheme: 'bearerAuth')])]
#[OAS\Info(
    title: 'API',
    description: 'Every error is RFC 9457 problem details (application/problem+json) with a machine-readable `code`. '
    . 'Messages follow Accept-Language (en-US, pt-BR).',
    version: '0.2.0',
)]
#[OAS\Server(url: '/', description: 'This origin: the frontend and the API share it')]
#[OAS\Security\Scheme(
    type: 'http',
    description: 'An access token from POST /api/auth/login or /api/auth/refresh.',
    scheme: 'bearer',
    bearerFormat: 'JWT',
    component: 'bearerAuth',
)]
#[OAS\Tag(name: 'auth', description: 'Sign-up, sign-in, sessions and passwords')]
#[OAS\Tag(name: 'users', description: 'The signed-in user and the users admin')]
#[OAS\Tag(name: 'system', description: 'Health')]
final class OpenApiSpec {}
