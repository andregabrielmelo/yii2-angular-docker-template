<?php

declare(strict_types=1);

namespace app\core\rest;

use app\core\auth\JwtHttpBearerAuth;
use app\core\exceptions\StaleRecordException;
use app\core\exceptions\ValidationException;
use app\core\helpers\CorsHelper;
use Override;
use Yii;
use yii\base\InvalidConfigException;
use yii\base\Model;
use yii\db\StaleObjectException;
use yii\filters\ContentNegotiator;
use yii\filters\Cors;
use yii\filters\RateLimiter;
use yii\rest\Controller as YiiController;
use yii\web\Response;

/**
 * Base class of the API's controllers: JSON (or XML, when the client's Accept asks for it),
 * bearer-token authentication for every action except those in $noAuthActions, and validate()
 * for request models.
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
     * @throws InvalidConfigException
     */
    public function behaviors(): array
    {
        $behaviors = parent::behaviors();

        // Added again below, after CORS: the rate limiter must run after the authenticator, or it
        // never sees the signed-in user.
        unset($behaviors['authenticator'], $behaviors['rateLimiter']);

        $behaviors['corsFilter'] = [
            'class' => Cors::class,
            'cors' => [
                'Origin' => CorsHelper::allowedOrigins(),
                'Access-Control-Request-Method' => ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
                'Access-Control-Request-Headers' => ['Authorization', 'Content-Type', 'Accept-Language', 'X-Request-ID'],
                'Access-Control-Allow-Credentials' => true,
                'Access-Control-Max-Age' => 3600,
                'Access-Control-Expose-Headers' => ['X-Request-ID', 'Content-Disposition'],
            ],
        ];
        $behaviors['authenticator'] = [
            'class' => JwtHttpBearerAuth::class,
            'optional' => [...$this->noAuthActions, 'options'],
        ];
        // Signed-in users get User::getRateLimit(); guests are skipped. Per-IP limits on the
        // public endpoints belong in nginx (the TODO in frontend/docker/nginx/default.conf.template).
        $behaviors['rateLimiter'] = [
            'class' => RateLimiter::class,
        ];
        $behaviors['contentNegotiator'] = [
            'class' => ContentNegotiator::class,
            'formats' => [
                'application/json' => Response::FORMAT_JSON,
                'application/xml' => Response::FORMAT_XML,
            ],
            'languages' => Yii::$app?->params['languages'] ?? [],
        ];

        return $behaviors;
    }

    /**
     * Saving an outdated version of a record (optimistic locking) answers a 409 stale_record.
     *
     * @param string $id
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
            throw new ValidationException($model->errors);
        }

        return $model;
    }
}
