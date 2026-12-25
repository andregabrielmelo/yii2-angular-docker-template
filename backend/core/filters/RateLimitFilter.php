<?php

declare(strict_types=1);

namespace app\core\filters;

use app\core\exceptions\ApiException;
use app\core\exceptions\ErrorCode;
use Closure;
use yii\base\ActionFilter;
use yii\caching\CacheInterface;
use yii\di\Instance;
use yii\web\Request;
use yii\web\Response;

use function count;
use function is_array;
use function is_scalar;

/**
 * Limits how often an action runs per client: at most $limit requests per $window seconds,
 * counted per action, client IP and, optionally, a value from the request ($key, such as the
 * email being signed in). Past the limit: 429 problem details with Retry-After.
 *
 * ```php
 * 'loginLimit' => [
 *     'class' => RateLimitFilter::class,
 *     'only' => ['login'],
 *     'limit' => 10,
 *     'window' => 900,
 *     'key' => fn (Request $request) => $request->getBodyParam('email'),
 * ],
 * ```
 *
 * Counts live in the cache, so they are per server unless the cache is shared (Redis).
 */
final class RateLimitFilter extends ActionFilter
{
    public int $limit = 10;
    public int $window = 900;
    /** @var Closure(Request): mixed|null */
    public ?Closure $key = null;
    /** @var CacheInterface|string */
    public $cache = 'cache';

    public function beforeAction($action): bool
    {
        $request = Instance::ensure('request', Request::class);
        $cache = Instance::ensure($this->cache, CacheInterface::class);
        $extra = $this->key instanceof Closure ? ($this->key)($request) : '';
        $cacheKey = [self::class, $action->getUniqueId(), $request->getUserIP(), is_scalar($extra) ? mb_strtolower(trim((string) $extra)) : ''];

        $now = time();
        $entry = $cache->get($cacheKey);
        [$count, $resetAt] = is_array($entry) && count($entry) === 2 && $entry[1] > $now ? $entry : [0, $now + $this->window];
        if ($count >= $this->limit) {
            Instance::ensure('response', Response::class)->getHeaders()->set('Retry-After', (string) ($resetAt - $now));

            throw new ApiException(429, ErrorCode::TooManyRequests);
        }
        $cache->set($cacheKey, [$count + 1, $resetAt], $resetAt - $now);

        return parent::beforeAction($action);
    }
}
