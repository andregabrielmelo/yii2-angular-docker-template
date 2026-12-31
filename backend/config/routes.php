<?php

declare(strict_types=1);

use yii\rest\UrlRule;

/*
 * The API's URL rules. Every route lives under /api, the prefix nginx and the Angular dev
 * server send to PHP, so nothing rewrites paths: the endpoints under /api/v1, the version of their
 * contract (ADR 009), and the health check, a probe for the infrastructure, outside it. Parsing is
 * strict: a URL no rule matches is a 404.
 */

return [
    'GET,HEAD api/health-check' => 'site/health-check',

    'POST api/v1/auth/<action:(register|confirm-email|resend-confirmation|login|refresh|forgot-password|reset-password|change-password)>' => 'v1/auth/<action>',

    'GET,HEAD api/v1/users/me' => 'v1/me/view',
    'PATCH api/v1/users/me' => 'v1/me/update',
    // GET/POST /api/v1/users, GET/PUT/PATCH/DELETE /api/v1/users/{id}, OPTIONS on both.
    ['class' => UrlRule::class, 'prefix' => 'api/v1', 'pluralize' => false, 'controller' => ['users' => 'v1/users']],
];
