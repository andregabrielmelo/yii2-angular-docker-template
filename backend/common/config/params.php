<?php

declare(strict_types=1);

use common\core\helpers\Env;

return [
    // The sender of every email the app sends.
    'mailer.from' => [Env::string('MAILER_FROM', 'no-reply@example.com') => Env::string('APP_NAME', 'App')],
];
