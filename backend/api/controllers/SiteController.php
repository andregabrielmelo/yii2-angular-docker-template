<?php

declare(strict_types=1);

namespace api\controllers;

use Throwable;
use Yii;
use yii\db\Connection;
use yii\di\Instance;
use yii\rest\Controller;
use yii\web\Response;

/**
 * Endpoints that belong to no resource: the health check that Compose and the deployment probe.
 */
final class SiteController extends Controller
{
    public function behaviors(): array
    {
        $behaviors = parent::behaviors();
        // Public endpoints, and there are no users yet to authenticate or rate limit.
        unset($behaviors['authenticator'], $behaviors['rateLimiter']);

        return $behaviors;
    }

    /**
     * 200 when the API and what it depends on work, 503 otherwise. The body names each check
     * without details, so it is safe to expose.
     *
     * @return array{status: string, checks: array<string, string>}
     */
    public function actionHealthCheck(): array
    {
        $checks = [
            'db' => $this->databaseIsReachable(),
        ];
        $healthy = !\in_array(false, $checks, true);

        Instance::ensure('response', Response::class)->setStatusCode($healthy ? 200 : 503);

        return [
            'status' => $healthy ? 'ok' : 'unavailable',
            'checks' => array_map(static fn(bool $ok): string => $ok ? 'ok' : 'failing', $checks),
        ];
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

    private function databaseIsReachable(): bool
    {
        try {
            Instance::ensure('db', Connection::class)->createCommand('SELECT 1')->queryScalar();

            return true;
        } catch (Throwable $e) {
            Yii::error($e, __METHOD__);

            return false;
        }
    }
}
