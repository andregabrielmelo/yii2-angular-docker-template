<?php

declare(strict_types=1);

namespace app\controllers;

use app\core\rest\Controller;
use OpenApi\Spec as OAS;
use Override;
use Throwable;
use Yii;
use yii\db\Connection;
use yii\di\Instance;
use yii\web\Response;

use function in_array;

/**
 * Endpoints that belong to no resource: the health check that Compose and the deployment probe.
 */
#[OAS\Schema(
    type: 'object',
    properties: [
        new OAS\Property(property: 'status', schema: new OAS\Schema(type: 'string', enum: ['ok', 'unavailable'])),
        new OAS\Property(property: 'checks', schema: new OAS\Schema(type: 'object', additionalProperties: new OAS\Schema\AdditionalProperties(type: 'string', enum: ['ok', 'failing']), example: ['db' => 'ok'])),
    ],
    required: ['status', 'checks'],
    component: 'HealthStatus',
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
    #[OAS\Operation\Get(
        path: '/api/health-check',
        operationId: 'healthCheck',
        summary: 'Health',
        description: 'For load balancers and Compose healthchecks: 503 when the database is unreachable.',
        tags: ['system'],
        responses: [
            new OAS\Response(response: 200, description: 'Healthy.', content: new OAS\MediaType\Json(ref: '#/components/schemas/HealthStatus')),
            new OAS\Response(response: 503, description: 'Unhealthy.', content: new OAS\MediaType\Json(ref: '#/components/schemas/HealthStatus')),
        ],
        security: [],
    )]
    public function actionHealthCheck(): array
    {
        $checks = [
            'db' => $this->databaseIsReachable(),
        ];
        $healthy = !in_array(false, $checks, true);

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
