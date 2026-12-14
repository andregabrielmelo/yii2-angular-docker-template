<?php

declare(strict_types=1);

/*
 * The API's URL rules. Every route lives under /api, the prefix nginx and the Angular dev
 * server send to PHP, so nothing rewrites paths. Parsing is strict: a URL no rule matches is a 404.
 */

return [
    'GET,HEAD api/health-check' => 'site/health-check',
];
