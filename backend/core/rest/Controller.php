<?php

declare(strict_types=1);

namespace app\core\rest;

use app\core\exceptions\StaleRecordException;
use app\core\exceptions\ValidationException;
use app\core\helpers\CorsHelper;
use Override;
use Yii;
use yii\base\Model;
use yii\db\StaleObjectException;
use yii\filters\auth\HttpBearerAuth;
use yii\filters\ContentNegotiator;
use yii\filters\Cors;
use yii\rest\Controller as YiiController;
use yii\web\Response;

/**
 * Base class of the API's controllers: JSON only, bearer-token authentication for every action
 * except those in $noAuthActions, and validate() for request models.
 */
class Controller extends YiiController
{
    /** @var list<string> Public actions: they skip authentication entirely. */
    public array $noAuthActions = [];

    /** @var class-string|array<string, mixed> */
    #[Override]
    public $serializer = Serializer::class;

    /**
     * @return array<string, mixed>
     */
    public function behaviors(): array
    {
        $behaviors = parent::behaviors();
        $behaviors['contentNegotiator'] = [
            'class' => ContentNegotiator::class,
            'formats' => ['application/json' => Response::FORMAT_JSON],
            // Also negotiated as the app starts (config/web.php); again here so an app that
            // serves several requests (the functional tests) answers each in its own language.
            'languages' => Yii::$app?->params['languages'] ?? [],
        ];
        $behaviors['authenticator'] = [
            'class' => HttpBearerAuth::class,
            'except' => [...$this->noAuthActions, 'options'],
        ];
        // Rate limits are per endpoint (login, password reset), not a blanket per-user limit.
        unset($behaviors['rateLimiter']);

        $origins = CorsHelper::allowedOrigins();
        if ($origins !== []) {
            // First, so preflight requests are answered before authentication.
            $behaviors = ['corsFilter' => [
                'class' => Cors::class,
                'cors' => [
                    'Origin' => $origins,
                    'Access-Control-Request-Method' => ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
                    'Access-Control-Request-Headers' => ['Authorization', 'Content-Type', 'Accept-Language', 'X-Request-ID'],
                    'Access-Control-Allow-Credentials' => true,
                    'Access-Control-Max-Age' => 3600,
                    'Access-Control-Expose-Headers' => ['X-Request-ID', 'Content-Disposition'],
                ],
            ]] + $behaviors;
        }

        return $behaviors;
    }

    /**
     * Saving an outdated version of a record (optimistic locking) answers a 409.
     *
     * @param array<string, mixed> $params
     */
    public function runAction($id, $params = []): mixed
    {
        try {
            return parent::runAction($id, $params);
        } catch (StaleObjectException $e) { // @phpstan-ignore catch.neverThrown (Yii declares no @throws)
            throw new StaleRecordException(previous: $e);
        }
    }

    /**
     * Loads request data into a model and validates it; invalid data answers a 422 problem with
     * each field's errors.
     *
     * @template T of Model
     *
     * @param T $model
     * @param array<array-key, mixed> $data
     *
     * @return T
     *
     * @throws ValidationException
     */
    public function validate(Model $model, array $data): Model
    {
        $model->load($data, '');
        if (!$model->validate()) {
            throw ValidationException::fromModel($model);
        }

        return $model;
    }
}
