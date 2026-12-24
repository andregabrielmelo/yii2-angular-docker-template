<?php

declare(strict_types=1);

namespace app\core\openapi;

use OpenApi\Attributes as OA;

/**
 * The root of the OpenAPI description. Operations are attributes on the controllers, shapes on
 * the models and request models; Components holds what they share. `./yii openapi/export`
 * writes backend/openapi/openapi.json, which the frontend generates its types from.
 *
 * Every operation needs a bearer token unless it says `security: []`.
 */
#[OA\OpenApi(openapi: '3.1.0', security: [['bearerAuth' => []]])]
#[OA\Info(version: '0.2.0', description: 'Every error is RFC 9457 problem details (application/problem+json) with a machine-readable `code`. '
    . 'Messages follow Accept-Language (en-US, pt-BR).', title: 'API')]
#[OA\Server(url: '/', description: 'This origin: the frontend and the API share it')]
#[OA\SecurityScheme(
    securityScheme: 'bearerAuth',
    type: 'http',
    description: 'An access token from POST /api/auth/login or /api/auth/refresh.',
    bearerFormat: 'JWT',
    scheme: 'bearer',
)]
#[OA\Tag(name: 'auth', description: 'Sign-up, sign-in, sessions and passwords')]
#[OA\Tag(name: 'users', description: 'The signed-in user and the users admin')]
#[OA\Tag(name: 'system', description: 'Health')]
final class OpenApiSpec {}
