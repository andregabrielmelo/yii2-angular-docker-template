<?php

declare(strict_types=1);

namespace app\core\rest;

use app\core\auth\JwtHttpBearerAuth;
use app\core\exceptions\ValidationException;
use app\core\helpers\CorsHelper;
use Override;
use Yii;
use yii\base\Action;
use yii\base\InvalidConfigException;
use yii\base\Model;
use yii\filters\ContentNegotiator;
use yii\filters\Cors;
use yii\filters\RateLimiter;
use yii\rest\Controller as YiiController;
use yii\rest\Serializer;
use yii\web\ForbiddenHttpException;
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

    /**
     * Lists as `{items, _links, _meta: {totalCount, pageCount, currentPage, perPage}}`.
     *
     * @var class-string|array<string, mixed>
     */
    #[Override]
    public $serializer = [
        'class' => Serializer::class,
        'collectionEnvelope' => 'items',
    ];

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
                // No Access-Control-Allow-Credentials: the API reads no cookie, and the bearer token
                // travels in the Authorization header, which needs no credentials mode.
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
     * A model returned with validation errors (CreateAction, UpdateAction) throws a
     * ValidationException, so every 422 answers the same shape.
     *
     * @param Action<static> $action
     * @param mixed $result
     *
     * @throws ValidationException
     */
    #[Override]
    public function afterAction($action, $result): mixed
    {
        if ($result instanceof Model && $result->hasErrors()) {
            throw new ValidationException($result->errors);
        }

        return parent::afterAction($action, $result);
    }

    /**
     * Loads request data into a model and validates it; invalid data answers a 422 with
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

    /**
     * Refuses the request: the `access` filter's denyCallback. Logs who was refused what in the
     * business log, then a 403.
     *
     * @throws ForbiddenHttpException
     */
    public static function denyAccess(): never
    {
        $user = Yii::$app->user;
        Yii::info([
            'message' => 'Access denied',
            'route' => Yii::$app->requestedRoute,
            'user_id' => $user->isGuest ? null : $user->id,
        ], 'business');

        throw new ForbiddenHttpException(Yii::t('app/error', 'You are not allowed to do this.'));
    }
}
