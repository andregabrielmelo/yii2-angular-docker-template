<?php

declare(strict_types=1);

namespace api\controllers;

use common\core\rest\Controller;
use OpenApi\Attributes as OA;
use Override;
use Throwable;
use Yii;
use yii\db\Connection;
use yii\di\Instance;
use yii\web\Response;

/**
 * Endpoints that belong to no resource: the health check that Compose and the deployment probe.
 */
#[OA\Schema(
    schema: 'HealthStatus',
    required: ['status', 'checks'],
    properties: [
        new OA\Property(property: 'status', type: 'string', enum: ['ok', 'unavailable']),
        new OA\Property(property: 'checks', type: 'object', example: ['db' => 'ok'], additionalProperties: new OA\AdditionalProperties(type: 'string', enum: ['ok', 'failing'])),
    ],
    type: 'object',
)]
final class SiteController extends Controller
{
    #[Override]
    public array $noAuthActions = ['health-check'];

    /**
     * 200 when the API and what it depends on work, 503 otherwise. The body names each check
     * without details, so it is safe to expose.
     *
     * @return array{status: string, checks: array<string, string>}
     */
    #[OA\Get(
        path: '/api/health-check',
        operationId: 'healthCheck',
        description: 'For load balancers and Compose healthchecks: 503 when the database is unreachable.',
        summary: 'Health',
        security: [],
        tags: ['system'],
        responses: [
            new OA\Response(response: 200, description: 'Healthy.', content: new OA\JsonContent(ref: '#/components/schemas/HealthStatus')),
            new OA\Response(response: 503, description: 'Unhealthy.', content: new OA\JsonContent(ref: '#/components/schemas/HealthStatus')),
        ],
    )]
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
