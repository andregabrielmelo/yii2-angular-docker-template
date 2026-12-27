<?php

declare(strict_types=1);

namespace app\controllers;

use app\core\rest\Controller;
use Override;

/**
 * Endpoints that belong to no resource: the health check that Compose and the deployment probe.
 */
final class SiteController extends Controller
{
    #[Override]
    public array $noAuthActions = ['health-check'];

    /**
     * "OK" while the app answers. It checks nothing else, so a probe never restarts the API
     * because the database is slow.
     */
    public function actionHealthCheck(): string
    {
        return 'OK';
    }

    /**
     * @return array<string, list<string>>
     */
    protected function verbs(): array
    {
        return [
            'health-check' => ['GET', 'HEAD'],
        ];
    }
}
