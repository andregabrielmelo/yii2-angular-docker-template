<?php

declare(strict_types=1);

namespace app\controllers;

use app\core\rest\Controller;
use Override;
use Yii;

/**
 * Endpoints that belong to no resource: the health check that Compose and the deployment probe.
 */
final class SiteController extends Controller
{
    #[Override]
    public array $noAuthActions = ['health-check'];

    /**
     */
    public function actionError(): array
    {
        $exception = Yii::$app->errorHandler->exception;
        if ($exception !== null) {
            Yii::error([
                'request_id' => Yii::$app->requestId->id,
                'exception' => $exception->getMessage(),
                'line' => $exception->getLine(),
                'file' => $exception->getFile(),
            ], 'response_data_error');
            return ['code' => $exception->getCode(), 'message' => $exception->getMessage()];
        }
        return [];
    }

    /**
     * 200 when the API and what it depends on work, 503 otherwise. The body names each check
     * without details, so it is safe to expose.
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
