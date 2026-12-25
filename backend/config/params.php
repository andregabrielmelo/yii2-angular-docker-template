<?php

declare(strict_types=1);


return [
    // The languages the API answers in (Accept-Language), the default first. Full codes match
    // by prefix (pt-BR, en-US-x); the bare codes only exactly (browsers send them as
    // fallbacks: "pt-PT,pt;q=0.9"). Each needs its core/messages/<code>/ files.
    'languages' => [
        'en-US',
        'pt-BR',
        'en' => 'en-US',
        'pt' => 'pt-BR',
    ],
    // The sender of every email the app sends.
    'mailer.from' => [env('MAILER_FROM') ?? 'no-reply@example.com' => env('APP_NAME') ?? 'App'],
];
