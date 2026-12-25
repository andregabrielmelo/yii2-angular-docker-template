<?php

declare(strict_types=1);

use yii\rest\UrlRule;

/*
 * The API's URL rules. Every route lives under /api, the prefix nginx and the Angular dev
 * server send to PHP, so nothing rewrites paths. Parsing is strict: a URL no rule matches is a 404.
 */

return [
    'GET,HEAD api/health-check' => 'site/health-check',

    // The API reference (Scalar) and the description it reads, openapi/openapi.json (ADR 020).
    'GET,HEAD api/docs' => 'docs/index',
    'GET,HEAD api/docs/openapi.json' => 'docs/spec',

    'POST api/auth/<action:(register|confirm-email|resend-confirmation|login|refresh|logout|forgot-password|reset-password|change-password)>' => 'auth/auth/<action>',

    'GET,HEAD api/users/me' => 'users/me/view',
    'PATCH api/users/me' => 'users/me/update',
    // GET/POST /api/users, GET/PUT/PATCH/DELETE /api/users/{id}, OPTIONS on both.
    ['class' => UrlRule::class, 'prefix' => 'api', 'pluralize' => false, 'controller' => ['users' => 'users/users']],
];
