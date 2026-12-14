<?php

declare(strict_types=1);

use common\core\helpers\Env;

return [
    // The languages the API answers in (Accept-Language), the default first. Full codes match
    // by prefix (pt-BR, en-US-x); the bare codes only exactly (browsers send them as
    // fallbacks: "pt-PT,pt;q=0.9"). Each needs its common/core/messages/<code>/ files.
    'languages' => [
        'en-US',
        'pt-BR',
        'en' => 'en-US',
        'pt' => 'pt-BR',
    ],
    // The sender of every email the app sends.
    'mailer.from' => [Env::string('MAILER_FROM', 'no-reply@example.com') => Env::string('APP_NAME', 'App')],
];
